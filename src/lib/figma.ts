/** Tipos de src/data/paginas.json, usados só pelas seções que ainda mostram <Pendente>. */
export interface SecaoFigma {
  figma: string;
  componente: string;
  desktop: { id: string; h: number };
  mobile: { id: string; nome?: string; h: number } | null;
  textos: string[];
}
