<?php
/**
 * Section definitions for concept boards: id => [ emoji, label ].
 * Valid section ids: references, colors, drafts, final, unassigned.
 * Hub shows only folder cards for references, colors, drafts, final (unassigned items shown on hub).
 * Sections are logical only (stored in DB as positions[id].section); no physical dirs per section.
 */
$DECLANCONCEPTS_SECTIONS = [
  'references' => ['📚', 'Influences & References'],
  'colors'     => ['🎨', 'Colors'],
  'drafts'     => ['✏️', 'Drafts'],
  'final'      => ['✅', 'Final designs'],
  'unassigned' => ['📥', 'Unassigned'],
];
$DECLANCONCEPTS_SECTION_IDS = array_keys($DECLANCONCEPTS_SECTIONS);
$DECLANCONCEPTS_HUB_FOLDER_IDS = ['references', 'colors', 'drafts', 'final'];
