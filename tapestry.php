<?php
require_once __DIR__ . '/includes/require-login.php';

$concept_id = 'tapestry';
$concept_name = 'Tapestry';

$builtin_items_html = '
      <div class="board-item size-m" data-id="ref1" data-section="references"><img loading="lazy" decoding="async" src="https://thumbs.dreamstime.com/b/beautiful-tapestry-fabric-flowers-can-use-as-background-colorful-tapestry-fabric-surface-texture-109682622.jpg" alt="Tapestry fabric flowers"></div>
      <div class="board-item size-m" data-id="ref2" data-section="references"><img loading="lazy" decoding="async" src="https://thumbs.dreamstime.com/b/medieval-tapestry-fabric-pattern-28175975.jpg" alt="Medieval tapestry fabric pattern"></div>
      <div class="board-item size-m" data-id="ref3" data-section="references"><img loading="lazy" decoding="async" src="https://pdr-assets.b-cdn.net/collections/the-unicorn-tapestries-1495-1505/48350236531_9f1dba6146_b.jpg?width=1200&amp;height=850" alt="Unicorn Tapestries"></div>
      <div class="board-item size-m" data-id="ref4" data-section="references"><img loading="lazy" decoding="async" src="https://pdr-assets.b-cdn.net/collections/the-unicorn-tapestries-1495-1505/48350236866_1244b97304_c.jpg?width=1200&amp;height=850" alt="Unicorn Tapestries"></div>
      <div class="board-item size-m" data-id="ref5" data-section="references"><img loading="lazy" decoding="async" src="https://thumbs.dreamstime.com/b/intricate-embroidery-birds-flowers-dark-fabric-detailed-close-up-showcases-featuring-vibrant-high-resolution-368332676.jpg" alt="Embroidery birds and flowers"></div>
      <div class="board-item size-m" data-id="ref6" data-section="references"><img loading="lazy" decoding="async" src="https://garden.spoonflower.com/c/18470036/p/f/m/jbNJ3OJ-bdCuwWuAi5f2QBOTLDkqjvDaJAx_OjvN4znRbxcsRdEiqI4/Ancient%20Medieval%20Unicorn%20%2B%20Stag%20Midnight%20Floral%20Tapestry%20-%20JUMBO%2024%22%20Repeat.jpg" alt="Medieval Unicorn and Stag tapestry"></div>
      <div class="board-item size-m" data-id="ref7" data-section="references"><img loading="lazy" decoding="async" src="https://fabricdesigntreasures.com/cdn/shop/products/tapestry-fabric-floral-botanic-bird-gobelin-premium-133336.jpg?v=1696238616&amp;width=800" alt="Tapestry fabric floral botanic bird"></div>
      <div class="board-item size-m" data-id="ref8" data-section="references"><img loading="lazy" decoding="async" src="https://i.etsystatic.com/17294686/r/il/391cef/5992147388/il_570xN.5992147388_1ydk.jpg" alt="Tapestry"></div>
      <div class="board-item size-m" data-id="ref9" data-section="references"><img loading="lazy" decoding="async" src="https://s3.fabric-online.co.uk/application/wp-content/uploads/kew-gardens-ebony-1.webp" alt="Kew Gardens tapestry"></div>
      <div class="board-item size-m link-tile" data-id="link1" data-section="references"><a href="https://publicdomainreview.org/collection/the-unicorn-tapestries-1495-1505/" target="_blank" rel="noopener noreferrer"><span class="link-tile-icon">🔗</span><span class="link-tile-title">The Unicorn Tapestries (1495–1505)</span><span class="link-tile-url">publicdomainreview.org</span></a></div>
      <div class="board-item size-m link-tile" data-id="link2" data-section="references"><a href="https://www.hort.purdue.edu/newcrop/pdfs/unicorn-tapestry-plants.pdf" target="_blank" rel="noopener noreferrer"><span class="link-tile-icon">🔗</span><span class="link-tile-title">Unicorn Tapestry Plants (PDF)</span><span class="link-tile-url">hort.purdue.edu</span></a></div>
      <div class="board-item size-m" data-id="draft1" data-section="drafts"><img loading="lazy" decoding="async" src="assets/img/tapestry/Herbie-BirdtapestryDesignDraft.png" alt="Herbie Bird Tapestry Design Draft"></div>
      <div class="board-item size-m" data-id="draft2" data-section="drafts"><img loading="lazy" decoding="async" src="assets/img/tapestry/Herbie-FlowerTapestry1.png" alt="Herbie Flower Tapestry 1"></div>
      <div class="board-item size-m" data-id="draft3" data-section="drafts"><img loading="lazy" decoding="async" src="assets/img/tapestry/Herbie-FloralTapestry2.png" alt="Herbie Floral Tapestry 2"></div>
      <div class="board-item size-m" data-id="draft4" data-section="drafts"><img loading="lazy" decoding="async" src="assets/img/tapestry/Herbie-BirdtapestryDesignDraft.jpg" alt="Herbie Bird Tapestry Design Draft"></div>
      <div class="board-item size-m" data-id="final1" data-section="final" data-download="assets/img/tapestry/FINALS/Herbie-FloralTapestry2FINAL1.jpg"><img loading="lazy" decoding="async" src="assets/img/tapestry/FloralTapestry2FINAL1.jpg" alt="Floral Tapestry 2 - Final 1"></div>
      <div class="board-item size-m" data-id="final2" data-section="final" data-download="assets/img/tapestry/FINALS/Herbie-FloralTapestry2FINAL1NOTEXT.jpg"><img loading="lazy" decoding="async" src="assets/img/tapestry/FloralTapestry2FINAL1NOTEXT.jpg" alt="Floral Tapestry 2 - Final 1 (no text)"></div>
      <div class="board-item size-m" data-id="final3" data-section="final" data-download="assets/img/tapestry/FINALS/Herbie-FloralTapestry2fINAL2.jpg"><img loading="lazy" decoding="async" src="assets/img/tapestry/FloralTapestry2fINAL2.jpg" alt="Floral Tapestry 2 - Final 2"></div>
      <div class="board-item size-m" data-id="final4" data-section="final" data-download="assets/img/tapestry/FINALS/Herbie-FloralTapestry2FINAL2NOTEXT.jpg"><img loading="lazy" decoding="async" src="assets/img/tapestry/FloralTapestry2FINAL2NOTEXT.jpg" alt="Floral Tapestry 2 - Final 2 (no text)"></div>';

$default_layout = json_encode([
  'ref1'  => ['x' => 30,  'y' => 20,  'section' => 'references'],
  'ref2'  => ['x' => 320, 'y' => 20,  'section' => 'references'],
  'ref3'  => ['x' => 610, 'y' => 20,  'section' => 'references'],
  'ref4'  => ['x' => 30,  'y' => 220, 'section' => 'references'],
  'ref5'  => ['x' => 320, 'y' => 220, 'section' => 'references'],
  'ref6'  => ['x' => 610, 'y' => 220, 'section' => 'references'],
  'ref7'  => ['x' => 30,  'y' => 420, 'section' => 'references'],
  'ref8'  => ['x' => 320, 'y' => 420, 'section' => 'references'],
  'ref9'  => ['x' => 610, 'y' => 420, 'section' => 'references'],
  'link1' => ['x' => 30,  'y' => 620, 'section' => 'references'],
  'link2'  => ['x' => 320, 'y' => 620, 'section' => 'references'],
  'draft1' => ['x' => 30,  'y' => 20,  'section' => 'drafts'],
  'draft2' => ['x' => 320, 'y' => 20,  'section' => 'drafts'],
  'draft3' => ['x' => 610, 'y' => 20,  'section' => 'drafts'],
  'draft4' => ['x' => 30,  'y' => 220, 'section' => 'drafts'],
  'final1' => ['x' => 30,  'y' => 20,  'section' => 'final'],
  'final2' => ['x' => 320, 'y' => 20,  'section' => 'final'],
  'final3' => ['x' => 610, 'y' => 20,  'section' => 'final'],
  'final4' => ['x' => 30,  'y' => 220, 'section' => 'final'],
]);

require __DIR__ . '/includes/concept-template.php';
