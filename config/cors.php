<?php

return [
    // The workspace and API share an origin and an encrypted Laravel session.
    'paths' => ['api/*', 'schedules/*'],
    'allowed_origins' => [],
];
