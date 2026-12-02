<?php

use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;

require '/app/vendor/autoload.php';

// Fill the actual downloaded template using its column headings. With no records, inspect an export.
$input = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$in = tempnam(sys_get_temp_dir(), 'template');
$out = tempnam(sys_get_temp_dir(), 'filled');
try {
    file_put_contents($in, base64_decode($input['workbook'], true));
    $reader = new Reader;
    $reader->open($in);
    $writer = new Writer;
    $writer->openToFile($out);
    $contents = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        $name = $sheet->getName();
        $output = $contents ? $writer->addNewSheetAndMakeItCurrent() : $writer->getCurrentSheet();
        $output->setName($name);
        $values = [];
        foreach ($sheet->getRowIterator() as $row) {
            $values[] = $row->toArray();
            $writer->addRow(Row::fromValues($row->toArray()));
        }
        $contents[$name] = $values;
        foreach ($input['records'][$name] ?? [] as $record) {
            $writer->addRow(Row::fromValues(array_map(fn ($key) => $record[$key] ?? '', $values[0])));
        }
    }
    $writer->close();
    $reader->close();
    if (isset($input['records'])) {
        readfile($out);
    } else {
        echo json_encode($contents, JSON_THROW_ON_ERROR);
    }
} finally {
    unlink($in);
    unlink($out);
}
