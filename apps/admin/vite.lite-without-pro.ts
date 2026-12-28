import path from 'path';
import { normalizePath, type Plugin } from 'vite';

/**
 * Lite build only. Drops every src/pro/ file nothing uses, top-level text and schemas included, which
 * Rollup would otherwise keep in case they have side effects. Fails the build when one is still used.
 */
export function liteWithoutPro(srcDir: string): Plugin {
  const proDir = `${normalizePath(path.join(srcDir, 'pro'))}/`;

  return {
    name: 'yayloyalty-lite-without-pro',
    apply: 'build',
    config: () => ({
      build: { rollupOptions: { treeshake: { moduleSideEffects: (id) => !id.startsWith(proDir) } } },
    }),
    generateBundle(_options, bundle) {
      const leaked = Object.values(bundle)
        .flatMap((output) => (output.type === 'chunk' ? Object.entries(output.modules) : []))
        .filter(([id, module]) => id.startsWith(proDir) && module.renderedLength > 0)
        .map(([id]) => `  src/pro/${id.slice(proDir.length)}`);

      if (leaked.length > 0) {
        this.error(
          `Pro code in the Lite build. Import it from '@/pro' and use it only behind an IS_PRO_BUILD ternary:\n${leaked.join('\n')}`,
        );
      }
    },
  };
}
