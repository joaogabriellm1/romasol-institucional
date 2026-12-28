/**
 * Dados fixos do site (não editáveis pelo painel).
 * A URL pública fica em astro.config.mjs (`site`) e é lida em Astro.site.
 * Contatos, endereço e redes sociais ficam em src/content/configuracoes.json (editáveis pelo painel).
 */
export const SITE = {
  nome: 'Romasol Engenharia',
  idioma: 'pt-BR',
  locale: 'pt_BR',
  /** fuso usado para mostrar data e hora dos posts, independente do servidor de build */
  fuso: 'America/Sao_Paulo',
  corTema: '#020854',
} as const;

export interface Link { texto: string; href: string }

/** Menu principal (cabeçalho e menu mobile). */
export const MENU: Link[] = [
  { texto: 'Início', href: '/' },
  { texto: 'Soluções e Produtos', href: '/solucoes-e-produtos' },
  { texto: 'Projetos', href: '/projetos' },
  { texto: 'Sobre', href: '/sobre' },
  { texto: 'Blog', href: '/blog' },
  { texto: 'Contato', href: '/contato' },
];

/** Programa de indicação (botão "Indique e Ganhe" do cabeçalho). */
export const INDIQUE_URL = 'https://indicacao.romasolengenharia.com.br/';

/** Links do rodapé ("Links Rápidos"). */
export const LINKS_RODAPE: Link[] = [...MENU, { texto: 'Trabalhe Conosco', href: '/trabalhe-conosco' }];

/**
 * Páginas ainda não implementadas (mostram o marcador <Pendente>).
 * Ficam fora do sitemap e recebem noindex até ficarem prontas. Remova a linha ao implementar a página.
 */
export const PAGINAS_PENDENTES: RegExp[] = [
  /^\/landing\/?$/,
  /^\/solucoes-e-produtos\/[^/]+\/?$/, // páginas de produto, exceto as de PRODUTOS_PRONTOS
];

/** Páginas de produto já implementadas (slug). Acrescente aqui ao terminar uma. */
export const PRODUTOS_PRONTOS = ['energia-solar-residencial', 'kits-para-energia-solar', 'sistema-solar-hibrido', 'sistema-solar-off-grid', 'bess-armazenamento-de-energia', 'carregadores-para-veiculos-eletricos', 'monitoramento-de-energia', 'bicicletas-eletricas'];

export const PRODUTOS_FORA_DO_SITE = ['sistema-solar-on-grid'];

export const paginaPendente = (caminho: string) => {
  const produto = caminho.match(/^\/solucoes-e-produtos\/([^/]+)\/?$/)?.[1];
  if (produto && PRODUTOS_PRONTOS.includes(produto)) return false;
  return PAGINAS_PENDENTES.some((r) => r.test(caminho));
};
