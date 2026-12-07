/** The lines the merchant typed that the server's CSS cleaning removed or changed, each once. */
export function removedCssLines(sent: string, saved: string): string[] {
  const kept = new Set(saved.split('\n').map((line) => line.trim()));
  const removed = sent
    .split('\n')
    .map((line) => line.trim())
    .filter((line) => line !== '' && !kept.has(line));

  return [...new Set(removed)];
}
