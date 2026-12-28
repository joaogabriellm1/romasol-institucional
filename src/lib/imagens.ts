import { fluido } from '@/lib/fluido';

/** Mesma área útil dos containers, sem var() (não é aceito pelo atributo sizes). */
export function tamanhoColuna(largura: number, base = 1440): string {
  return `calc(min(${base}px, 100vw - 2 * ${fluido(35, 240)}) * ${largura / base})`;
}

/**
 * Limita os candidatos à resolução da origem e reaproveita o maior no src de fallback.
 * Sem width explícito, o Astro também converteria o original inteiro fora do srcset.
 * A proporção opcional recorta no build apenas caixas com proporção fixa no CSS.
 */
export function opcoesImagem(src: ImageMetadata, larguras: readonly number[], proporcao = src.width / src.height) {
  const limite = Math.min(src.width, Math.floor(src.height * proporcao));
  const widths = [...new Set(larguras.map((largura) => Math.min(largura, limite)))].sort((a, b) => a - b);
  const width = widths[widths.length - 1];
  return { src, widths, width, height: Math.round(width / proporcao), format: 'webp' as const, fit: 'cover' as const };
}
