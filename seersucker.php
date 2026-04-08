<?php
require_once __DIR__ . '/includes/require-login.php';

$concept_id = 'seersucker';
$concept_name = 'Seersucker';

$builtin_items_html = '
      <div class="board-item size-portrait" data-id="img7" data-section="references"><img loading="lazy" decoding="async" src="https://hopeandhenry.com/cdn/shop/files/S18B201WA-Studio-2.jpg?v=1747860295" alt="Family wearing seersucker on Easter Sunday"></div>
      <div class="board-item note size-note-wide sticky-tilt-left" data-id="note1" data-section="references"><strong>Seersucker: Origins and Character</strong><br>Seersucker originated in South Asia, its name drawn from Persian words meaning milk and sugar. Through British colonial trade it reached the West and became a warm weather staple in the United States.</div>
      <div class="board-item note size-note-wide sticky-tilt-right" data-id="note2" data-section="references"><strong>Seersucker and Spring Traditions</strong><br>Seersucker became culturally associated with Easter Sunday as a marker of the shift into spring. In the American South especially, Easter services signaled the move toward lighter fabrics and pastel colors.</div>
      <div class="board-item note size-note-wide sticky-tilt-left" data-id="note3" data-section="references"><strong>Seersucker in the American South</strong><br>Seersucker is especially well loved in the South because it performs well in heat and humidity, with its puckered weave allowing air to circulate.</div>
      <div class="board-item note size-note-wide sticky-tilt-right" data-id="note6" data-section="references"><strong>Side Note: Personal Connection</strong><br>I was introduced to seersucker while serving in South Carolina, where it was very much part of local dress culture.</div>
      <div class="board-item size-l" data-id="img1" data-section="colors"><img loading="lazy" decoding="async" src="assets/img/seersucker/seersuckercolortexture.jpg" alt="Seersucker color texture"></div>
      <div class="board-item size-m" data-id="img2" data-section="drafts"><img loading="lazy" decoding="async" src="assets/img/seersucker/seersuckerdesign1.png" alt="Design 1"></div>
      <div class="board-item size-m" data-id="img3" data-section="drafts"><img loading="lazy" decoding="async" src="assets/img/seersucker/seersuckerdesignbunnies.png" alt="Design bunnies"></div>
      <div class="board-item size-m" data-id="img4" data-section="drafts"><img loading="lazy" decoding="async" src="assets/img/seersucker/seersuckerdesignbunniesglasses.png" alt="Design bunnies glasses"></div>
      <div class="board-item size-s" data-id="img5" data-section="drafts"><img loading="lazy" decoding="async" src="assets/img/seersucker/seersuckertexturewrinkles.jpg" alt="Texture wrinkles"></div>
      <div class="board-item size-s" data-id="img6" data-section="drafts"><img loading="lazy" decoding="async" src="assets/img/seersucker/seersuckertexturewrinkles2.jpg" alt="Texture wrinkles 2"></div>
      <div class="board-item note size-note sticky-tilt-right" data-id="note4" data-section="drafts"><strong>Bunnies Design</strong><br>Light pink bunnies appear as simple printed icons, referencing spring and Easter.</div>
      <div class="board-item note size-note sticky-tilt-left" data-id="note5" data-section="drafts"><strong>Bunnies with Glasses Design</strong><br>The bunny icons are shown wearing small glasses as a nod to what the design is for.</div>
      <div class="board-item size-m" data-id="img8" data-section="drafts"><img loading="lazy" decoding="async" src="assets/img/seersucker/seersuckbunnyglassesembroidered.png" alt="Seersucker bunny glasses embroidered"></div>';

$default_layout = json_encode([
  'img1'  => ['x' => 30,  'y' => 20,  'section' => 'colors'],
  'img2'  => ['x' => 30,  'y' => 20,  'section' => 'drafts'],
  'img3'  => ['x' => 310, 'y' => 20,  'section' => 'drafts'],
  'img4'  => ['x' => 590, 'y' => 20,  'section' => 'drafts'],
  'img5'  => ['x' => 30,  'y' => 200, 'section' => 'unassigned'],
  'img6'  => ['x' => 250, 'y' => 200, 'section' => 'unassigned'],
  'img7'  => ['x' => 30,  'y' => 20,  'section' => 'references'],
  'note1' => ['x' => 320, 'y' => 20,  'section' => 'references'],
  'note2' => ['x' => 580, 'y' => 20,  'section' => 'references'],
  'note3' => ['x' => 320, 'y' => 220, 'section' => 'references'],
  'note4' => ['x' => 470, 'y' => 200, 'section' => 'unassigned'],
  'note5' => ['x' => 30,  'y' => 400, 'section' => 'drafts'],
  'note6' => ['x' => 580, 'y' => 220, 'section' => 'references'],
  'img8'  => ['x' => 870, 'y' => 20,  'section' => 'drafts'],
]);

require __DIR__ . '/includes/concept-template.php';
