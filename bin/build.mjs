// Copies the grid's browser assets into resources/dist (minified when esbuild is installed).
import { copyFile, mkdir } from 'node:fs/promises'
import { dirname, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..')
const assets = [
  ['resources/js/filament-grid.js', 'resources/dist/filament-grid.js'],
  ['resources/css/filament-grid.css', 'resources/dist/filament-grid.css'],
]

let esbuild = null

try {
  esbuild = await import('esbuild')
} catch {
  // Plain copy.
}

await mkdir(resolve(root, 'resources/dist'), { recursive: true })

for (const [source, target] of assets) {
  if (esbuild) {
    await esbuild.build({
      entryPoints: [resolve(root, source)],
      outfile: resolve(root, target),
      minify: true,
      format: source.endsWith('.js') ? 'esm' : undefined,
      target: ['es2020'],
      logLevel: 'warning',
    })
  } else {
    await copyFile(resolve(root, source), resolve(root, target))
  }

  console.log(`built ${target}`)
}
