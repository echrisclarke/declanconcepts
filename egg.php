<?php
require_once __DIR__ . '/includes/require-login.php';

$concept_id = 'egg';
$concept_name = 'Egg';

$builtin_items_html = '
      <div class="board-item size-l" data-id="img1" data-section="references"><img loading="lazy" decoding="async" src="assets/img/egg/Eggpainting.jpg" alt="Egg painting, 2013"></div>
      <div class="board-item note size-note-wide sticky-tilt-right" data-id="note1" data-section="references"><strong>Egg (2013)</strong><br>A painting I did in 2013 as a color study.</div>
      <div class="board-item size-l" data-id="draft1" data-section="drafts"><img loading="lazy" decoding="async" src="assets/img/egg/EggpaintingDesign.jpg" alt="Egg painting design"></div>';

$default_layout = json_encode([
  'img1'   => ['x' => 80,  'y' => 120, 'section' => 'references'],
  'note1'  => ['x' => 400, 'y' => 140, 'section' => 'references'],
  'draft1' => ['x' => 80,  'y' => 120, 'section' => 'drafts'],
]);

require __DIR__ . '/includes/concept-template.php';
