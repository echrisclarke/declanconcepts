import { build } from 'esbuild';
import { writeFileSync } from 'fs';
import { createHash } from 'crypto';
import { readFileSync } from 'fs';

const isWatch = process.argv.includes('--watch');

async function run() {
  const result = await build({
    entryPoints: ['assets/js/artboard.js'],
    bundle: false,
    minify: true,
    sourcemap: true,
    outdir: 'dist/js',
    entryNames: '[name].[hash]',
    metafile: true,
  });

  await build({
    entryPoints: ['assets/css/style.css'],
    bundle: true,
    minify: true,
    sourcemap: true,
    outdir: 'dist/css',
    entryNames: '[name].[hash]',
  });

  // Generate manifest mapping original names to hashed outputs
  const manifest = {};
  for (const [output, meta] of Object.entries(result.metafile.outputs)) {
    if (meta.entryPoint) {
      manifest[meta.entryPoint] = output;
    }
  }
  writeFileSync('dist/manifest.json', JSON.stringify(manifest, null, 2));
  console.log('Build complete.');
}

run().catch(e => { console.error(e); process.exit(1); });
