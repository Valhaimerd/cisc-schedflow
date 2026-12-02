import {copyFile, readFile} from 'node:fs/promises';
import {fileURLToPath} from 'node:url';
import {chromium} from 'playwright';

const source = new URL('../docs/03-api/openapi.yaml', import.meta.url);
const target = new URL('../docs/03-api/ITSD85_Final_BSIT4C_SchedFlow_APIReference.pdf', import.meta.url);
const api = JSON.parse(await readFile(source, 'utf8'));
const html = (value = '') => String(value).replaceAll('&', '&amp;').replaceAll('<', '&lt;')
    .replaceAll('>', '&gt;').replaceAll('"', '&quot;');
const code = (value) => '<code>' + html(value) + '</code>';
const pre = (value) => '<pre>' + html(typeof value === 'string' ? value : JSON.stringify(value)) + '</pre>';
const resolve = (value) => value.$ref ? value.$ref.slice(2).split('/').reduce((parent, key) => parent[key], api) : value;

function type(schema) {
    if (!schema) return 'any';
    if (schema.$ref) return schema.$ref.split('/').at(-1);
    if (schema.allOf) return schema.allOf.map(type).join(' + ');
    if (schema.oneOf) return schema.oneOf.map(type).join(' | ') + (schema.nullable ? ' | null' : '');
    if (schema.required && !schema.properties && !schema.items) return 'required ' + schema.required.join(', ');
    let label = schema.type;
    if (schema.enum) label = schema.enum.join(' / ');
    else if (schema.type === 'array') label = 'array of ' + type(schema.items);
    else if (schema.properties) {
        label = '{ ' + Object.entries(schema.properties).map(([key, property]) =>
            key + (schema.required?.includes(key) ? '' : '?') + ': ' + type(property)).join(', ') + ' }';
    } else if (schema.additionalProperties && schema.additionalProperties !== true) {
        label = 'map of ' + type(schema.additionalProperties);
    } else if (schema.format) label = schema.format;
    const limits = [];
    if (schema.minimum !== undefined) limits.push('min ' + schema.minimum);
    if (schema.maximum !== undefined) limits.push('max ' + schema.maximum);
    if (schema.minItems !== undefined) limits.push('at least ' + schema.minItems + ' items');
    if (schema.maxItems !== undefined) limits.push('at most ' + schema.maxItems + ' items');
    if (schema.maxLength !== undefined) limits.push('max ' + schema.maxLength + ' characters');
    if (schema.pattern) limits.push(schema.pattern);
    return label + (limits.length ? ' (' + limits.join(', ') + ')' : '') + (schema.nullable ? ' | null' : '');
}

function payload(content) {
    return Object.entries(content || {}).map(([mime, media]) => {
        const example = media.example === undefined ? resolve(media.schema).example : media.example;
        return '<div class="media"><small>' + html(mime) + '</small><p class="shape">' + html(type(media.schema)) +
            '</p>' + (example === undefined ? '' : pre(example)) + '</div>';
    }).join('');
}

function operation(path, method, op) {
    const params = (op.parameters || []).map(resolve);
    const query = params.filter((p) => p.in === 'query');
    const serviceHeaders = params.filter((p) => p.in === 'header' && p.name !== 'X-CSRF-TOKEN');
    const signature = op.security?.some((requirement) => Object.hasOwn(requirement, 'workerSignature'));
    const successes = Object.entries(op.responses).filter(([status, value]) => Number(status) < 400 || !value.$ref);
    const errors = Object.entries(op.responses).filter(([status, value]) => Number(status) >= 400 && value.$ref);
    return '<article class="operation"><h3>' + html(op.summary) + '</h3><div class="path">' +
        '<b>' + method.toUpperCase() + '</b> ' + html(path) + '</div><p class="role">' + html(op['x-role']) +
        (params.some((p) => p.name === 'X-CSRF-TOKEN') ? ' · Session CSRF token required' : '') + '</p><p>' +
        html(op.description.split('. ').slice(1).join('. ')) + '</p>' +
        (signature ? '<h4>Service authentication</h4><p>' + code('X-Tuki-Signature') + ' · ' +
            html(api.components.securitySchemes.workerSignature.description) + '</p>' : '') +
        serviceHeaders.map((p) => '<p>' + code(p.name) + ' · ' + html(p.description) + '</p>').join('') +
        (query.length ? '<h4>Query</h4><ul>' + query.map((p) => '<li>' + code(p.name) +
            (p.required ? ' (required)' : '') + ' · ' + html(type(p.schema)) + '. ' + html(p.description) + '</li>').join('') + '</ul>' : '') +
        (op.requestBody ? '<h4>Request</h4>' + payload(op.requestBody.content) : '') +
        successes.map(([status, res]) => '<h4>HTTP ' + status + ' · ' + html(res.description) + '</h4>' +
            (res.headers ? '<p>' + Object.entries(res.headers).map(([name, value]) => code(name) + ' · ' + html(value.description)).join(' ') + '</p>' : '') + payload(res.content)).join('') +
        (errors.length ? '<p class="errors"><b>Error responses</b> ' + errors.map(([status]) => status).join(', ') + '. See Error responses.</p>' : '') + '</article>';
}

function renderTag(tag) {
    const operations = Object.entries(api.paths).flatMap(([path, methods]) => Object.entries(methods)
        .filter(([, op]) => op.tags.includes(tag.name)).map(([method, op]) => operation(path, method, op)));
    return '<section' + (tag.name === 'Internal worker' ? ' class="worker"' : '') + '><h2>' + html(tag.name) + '</h2>' + operations.join('') + '</section>';
}
const sections = api.tags.filter((tag) => tag.name !== 'Internal worker').map(renderTag);
const internal = api.tags.filter((tag) => tag.name === 'Internal worker').map(renderTag);
const codes = [...new Set(Object.keys(api.components.responses).map((name) => name.match(/\d+$/)[0]))].sort();
const errors = codes.map((status) => {
    const v1 = api.components.responses['Api' + status];
    const ws = api.components.responses['Workspace' + status];
    const sample = (res) => {
        if (!res) return '';
        const data = res.content['application/json'];
        return data.examples ? Object.values(data.examples).map((item) => pre(item.value)).join('') : pre(data.example);
    };
    return '<article class="model"><h3>HTTP ' + status + '</h3><p>' + html((v1 || ws).description) + '</p>' +
        (v1 ? '<small>Versioned response</small>' + sample(v1) : '') + '<small>Workspace response</small>' + sample(ws) + '</article>';
}).join('');
const models = Object.entries(api.components.schemas).map(([name, schema]) =>
    '<article class="model"><h3>' + html(name) + '</h3><p class="shape">' + html(type(schema)) +
    '</p>' + (schema.example === undefined ? '' : pre(schema.example)) + '</article>').join('');

const style = [
    '@page {size:A4} * {box-sizing:border-box} body {margin:0;color:#182b24;font:9.6pt/1.37 Arial,sans-serif}',
    'section {margin-top:6mm} section:first-of-type, section.worker {break-before:page} h1 {font-size:38pt;line-height:1.08;letter-spacing:-1.3pt;color:#174e3e;margin:9mm 0}',
    'h2 {font-size:22pt;color:#174e3e;margin:0 0 6mm} h3 {font-size:14pt;color:#174e3e;margin:1mm 0}',
    'h4,small {font-size:8pt;font-weight:700;color:#38524b} h4 {margin:3mm 0 1mm} p {margin:1.7mm 0} ul {margin:1mm 0 2mm;padding-left:6mm}',
    'article {break-inside:avoid;border-top:1px solid #a4bbb3;padding:3mm 0 4mm} code,.path,pre,.shape {font:8.2pt/1.4 Consolas,monospace;overflow-wrap:anywhere}',
    'pre {white-space:pre-wrap;background:#f0f5f2;margin:1mm 0 2mm;padding:2mm 3mm;border-left:2px solid #528872}',
    '.path {font-size:9.3pt;padding-top:0.5mm}.path b {color:#12614c}.role,.errors {font-size:8.6pt;color:#465950}.role {font-weight:600}',
    '.media {margin:1mm 0}.media small {color:#596d64}.shape {color:#334a41}.cover {padding-top:8mm}.cover p {max-width:160mm;font-size:11pt;line-height:1.5;margin:3mm 0}',
    '.cover .eyebrow {font-size:10pt;color:#467060;text-transform:uppercase;letter-spacing:1.2pt}.cover h3 {margin-top:8mm}.cover ol {padding-left:6mm}',
    'h2,h3,h4 {break-after:avoid}.model {padding:2mm 0}.model .shape {margin-top:2mm}',
].join('\n');

const cover = '<div class="cover"><div class="eyebrow">ITSD 85 · BSIT 4C · Final project · D3</div><h1>CISC SchedFlow<br>API reference</h1>' +
    '<p>Use the published timetable, edit a private semester draft, or integrate with the existing scheduling workspace. This appendix describes the HTTP contract served by the application.</p>' +
    '<h3>Session and revision workflow</h3><ol><li>Read ' + code('GET /api/v1/auth/session') + '. Keep the session cookie and its CSRF token.</li>' +
    '<li>Post the authorized account credentials to ' + code('/api/v1/auth/login') + '. Return the cookie and token. Save the rotated cookie and token received on success.</li>' +
    '<li>Read a draft collection to obtain the current revision. Send it as ' + code('expectedRevision') + ' when creating, replacing or deleting a resource. After a 409, reload the affected draft before retrying.</li>' +
    '<li>Review changes in the workspace. Publishing requires an explicit registrar action.</li></ol>' +
    '<h3>Reading the entries</h3><p>Each operation includes its role, inputs, examples, successful response and error statuses. Names ending in a question mark are optional. Braced path parameters are UUIDs except for ' + code('{id}') +
    ' for a card or placement and ' + code('{task}') + ' for a worker action. JSON examples use fictional records. See Error responses and Schema dictionary for shared definitions.</p><p>' +
    code('/api/docs') + ' · Interactive reference<br>' + code('/api/openapi.yaml') + ' · Machine-readable contract<br>OpenAPI ' + html(api.openapi) + ' · API ' + html(api.info.version) + '</p></div>';

const browser = await chromium.launch();
try {
    const page = await browser.newPage();
    await page.setContent('<!doctype html><html lang="en"><head><meta charset="utf-8"><title>CISC SchedFlow API reference</title><style>' +
        style + '</style></head><body>' + cover + sections.join('') + '<section><h2>Error responses</h2>' + errors +
        '</section><section><h2>Schema dictionary</h2>' + models + '</section>' + internal.join('') + '</body></html>');
    await page.pdf({
        path: fileURLToPath(target), format: 'A4', printBackground: true, outline: true, tagged: true,
        margin: {top: '19mm', bottom: '17mm', left: '18mm', right: '18mm'},
        displayHeaderFooter: true,
        headerTemplate: '<div style="font:8px Arial;color:#52685e;margin:0 18mm;width:100%">CISC SCHEDFLOW · API REFERENCE</div>',
        footerTemplate: '<div style="font:8px Arial;color:#52685e;margin:0 18mm;width:100%;text-align:right">D3 · <span class="pageNumber"></span> / <span class="totalPages"></span></div>',
    });
    // Sections 6.5 and 10.3 of the course guide name two export locations.
    await copyFile(source, new URL('../docs/api/openapi.yaml', import.meta.url));
} finally {
    await browser.close();
}
