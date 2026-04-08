<?php
require_once __DIR__ . '/includes/require-login.php';

$concept_id = 'japanese-designs';
$concept_name = 'Japanese Designs';

$builtin_items_html = '
      <div class="board-item size-m" data-id="ref1" data-section="references"><img loading="lazy" decoding="async" src="https://pdr-assets.b-cdn.net/collections/shin-bijutsukai/shin-bijutsukai-0087.jpeg?width=600&amp;height=1200" alt="Shin Bijutsukai design 0087"></div>
      <div class="board-item size-m" data-id="ref2" data-section="references"><img loading="lazy" decoding="async" src="https://pdr-assets.b-cdn.net/collections/shin-bijutsukai/shin-bijutsukai-0036.jpeg?width=600&amp;height=1200" alt="Shin Bijutsukai design 0036"></div>
      <div class="board-item size-m" data-id="ref3" data-section="references"><img loading="lazy" decoding="async" src="https://pdr-assets.b-cdn.net/collections/shin-bijutsukai/shin-bijutsukai-0016.jpeg?width=600&amp;height=1200" alt="Shin Bijutsukai design 0016"></div>
      <div class="board-item size-m" data-id="ref4" data-section="references"><img loading="lazy" decoding="async" src="https://pdr-assets.b-cdn.net/collections/shin-bijutsukai/shin-bijutsukai-0141.jpeg?width=600&amp;height=1200" alt="Shin Bijutsukai design 0141"></div>
      <div class="board-item size-m link-tile" data-id="link1" data-section="references"><a href="https://publicdomainreview.org/collection/japanese-designs-1902/" target="_blank" rel="noopener noreferrer"><span class="link-tile-icon">🔗</span><span class="link-tile-title">Japanese Designs (1902)</span><span class="link-tile-url">publicdomainreview.org</span></a></div>
      <div class="board-item size-m" data-id="draft1" data-section="drafts"><img loading="lazy" decoding="async" src="assets/img/japanese-designs/JapaneseDraftDesign1.png" alt="Japanese Draft Design 1"></div>
      <div class="board-item size-m" data-id="draft2" data-section="drafts"><img loading="lazy" decoding="async" src="assets/img/japanese-designs/Herbie-JapaneseDraftDesign1.png" alt="Herbie Japanese Draft Design 1"></div>
      <div class="board-item size-m" data-id="draft3" data-section="drafts"><img loading="lazy" decoding="async" src="assets/img/japanese-designs/Herbie-JapaneseDesignConcept2.png" alt="Herbie Japanese Design Concept 2"></div>
      <div class="board-item size-m" data-id="draft4" data-section="drafts"><img loading="lazy" decoding="async" src="assets/img/japanese-designs/Herbie-JapaneseDesignConcept3.png" alt="Herbie Japanese Design Concept 3"></div>
      <div class="board-item size-m" data-id="final1" data-section="final" data-download="assets/img/japanese-designs/FINALS/Herbie-JapaneseDesignConcept2Glasses.jpg"><img loading="lazy" decoding="async" src="assets/img/japanese-designs/JapaneseDesignConcept2Glasses.jpg" alt="Japanese Design Concept 2 - Glasses"></div>
      <div class="board-item size-m" data-id="final2" data-section="final" data-download="assets/img/japanese-designs/FINALS/Herbie-JapaneseDesignConcept2Tree.jpg"><img loading="lazy" decoding="async" src="assets/img/japanese-designs/JapaneseDesignConcept2Tree.jpg" alt="Japanese Design Concept 2 - Tree"></div>';

$default_layout = json_encode([
  'ref1'  => ['x' => 30,  'y' => 20,  'section' => 'references'],
  'ref2'  => ['x' => 320, 'y' => 20,  'section' => 'references'],
  'ref3'  => ['x' => 30,  'y' => 220, 'section' => 'references'],
  'ref4'  => ['x' => 320, 'y' => 220, 'section' => 'references'],
  'link1'  => ['x' => 30,  'y' => 420, 'section' => 'references'],
  'draft1' => ['x' => 30,  'y' => 20,  'section' => 'drafts'],
  'draft2' => ['x' => 320, 'y' => 20,  'section' => 'drafts'],
  'draft3' => ['x' => 30,  'y' => 220, 'section' => 'drafts'],
  'draft4' => ['x' => 320, 'y' => 220, 'section' => 'drafts'],
  'final1' => ['x' => 30,  'y' => 20,  'section' => 'final'],
  'final2' => ['x' => 320, 'y' => 20,  'section' => 'final'],
]);

require __DIR__ . '/includes/concept-template.php';
