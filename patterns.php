<?php
require_once __DIR__ . '/includes/require-login.php';

$concept_id = 'patterns';
$concept_name = 'Patterns';

$builtin_items_html = '';

$default_layout = json_encode([]);

require __DIR__ . '/includes/concept-template.php';
