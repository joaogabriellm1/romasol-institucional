// Componentes usados pelas páginas de produto (rota dinâmica). Gerado a partir de src/data/paginas.json.
import HeroPagina from '@/components/secoes/compartilhadas/HeroPagina.astro';
import Apresentacao from '@/components/secoes/produtos/Apresentacao.astro';
import ComoFunciona from '@/components/secoes/compartilhadas/ComoFunciona.astro';
import CtaFinal from '@/components/secoes/compartilhadas/CtaFinal.astro';
import Kits from '@/components/secoes/produtos/Kits.astro';
import Eletropostos from '@/components/secoes/produtos/Eletropostos.astro';
import Modelos from '@/components/secoes/produtos/Modelos.astro';

export const componentesProduto = {
  'compartilhadas/HeroPagina': HeroPagina,
  'produtos/Apresentacao': Apresentacao,
  'compartilhadas/ComoFunciona': ComoFunciona,
  'compartilhadas/CtaFinal': CtaFinal,
  'produtos/Kits': Kits,
  'produtos/Eletropostos': Eletropostos,
  'produtos/Modelos': Modelos,
} as const;
