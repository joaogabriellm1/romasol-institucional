/**
 * Valor fluido: exatamente `mobile` até 480 px de largura e `desktop` a partir de 1920 px,
 * interpolando linearmente no meio. Ex.: fluido(16, 38)
 */
export const MOBILE = 480;
export const DESKTOP = 1920;

export function fluido(mobile: number, desktop: number): string {
  if (mobile === desktop) return `${mobile}px`;
  const min = Math.min(mobile, desktop);
  const max = Math.max(mobile, desktop);
  const delta = +(desktop - mobile).toFixed(3);
  return `clamp(${min}px, calc(${mobile}px + ${delta} * (100vw - ${MOBILE}px) / ${DESKTOP - MOBILE}), ${max}px)`;
}
