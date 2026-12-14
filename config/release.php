<?php

$version = base_path('VERSION');

return ['number' => is_file($version) ? trim(file_get_contents($version)) : '0.2.2'];
