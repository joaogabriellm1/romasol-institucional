/**
 * Converte um objeto em variáveis CSS para o atributo `style`.
 * { gap: '10px', tFs: fluido(16, 24) } → "--gap:10px;--tFs:clamp(...)"
 *
 * Convenção dos nomes nas seções: prefixo = elemento, sufixo = propriedade.
 *   prefixos  t título · s subtítulo · p parágrafo · f foto · b botão/brilho · g grupo/grade · r rótulo · c campo/coluna
 *   sufixos   Fs font-size · Lh line-height · W largura · H altura · R raio · Topo margem acima · Gap espaço entre itens
 * Ex.: tFs = tamanho da fonte do título, pTopo = espaço acima do parágrafo.
 * Proporções vêm como calc(medida / referência * 100%), com as medidas do layout em px.
 */
export function varsCss(vars: Record<string, string | number | undefined>): string {
  return Object.entries(vars)
    .filter(([, valor]) => valor !== undefined)
    .map(([nome, valor]) => `--${nome}:${valor}`)
    .join(';');
}
