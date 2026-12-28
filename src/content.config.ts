/**
 * Conteúdo editável pelo painel (Sveltia CMS em /admin/).
 *
 *   blog                src/content/blog/*.md                um arquivo Markdown por post
 *   categorias_blog     src/content/categorias-blog.json     categorias dos posts do blog (arquivo único)
 *   configuracoes       src/content/configuracoes.json       contatos, endereço e redes sociais (singleton)
 *   kits                src/content/kits/*.json              modelos de kit nas páginas de produto
 *   categorias_modelos  src/content/categorias-modelos.json  abas de categorias de veículos elétricos (arquivo único)
 *   modelos             src/content/modelos/*.json           veículos elétricos (Bicicletas Elétricas)
 *   projetos            src/content/projetos/*.json          galeria de projetos (Home e página Projetos)
 *   tipos_projetos      src/content/tipos-projetos.json      etiquetas de tipo de instalação dos projetos (arquivo único)
 *   avaliacoes          src/content/avaliacoes.json          depoimentos de clientes do Google (arquivo único)
 *
 * O schema valida tudo no build: se o painel gravar algo fora do formato, o build falha com a mensagem do campo.
 * Os campos espelham public/admin/config.yml; ao mudar um, mude o outro.
 */
import { defineCollection } from 'astro:content';
import { file, glob } from 'astro/loaders';
import { z } from 'astro/zod';

/** Campos vazios do painel ("" ou null) viram `undefined`, para os opcionais funcionarem. */
const vazioParaIndefinido = (valor: unknown) => (valor === '' || valor === null ? undefined : valor);
const opcional = <T extends z.ZodType>(tipo: T) => z.preprocess(vazioParaIndefinido, tipo.optional());

/**
 * O painel grava imagens como "/src/assets/blog/foto.jpg" (caminho no repositório).
 * O Astro resolve o caminho relativo ao arquivo de conteúdo para otimizar a imagem:
 * - subpastas (`src/content/blog/*.md`, `kits/*.json`, `modelos/*.json`, `projetos/*.json`) → `../../assets/`
 * - arquivos na raiz de `src/content/` (`avaliacoes.json`) → `../assets/`
 */
const caminhoDoPainel = (valor: unknown) =>
  typeof valor === 'string' ? valor.replace(/^\/?src\/assets\//, '../../assets/') : valor;
const caminhoDoPainelRaiz = (valor: unknown) =>
  typeof valor === 'string' ? valor.replace(/^\/?src\/assets\//, '../assets/') : valor;

const blog = defineCollection({
  loader: glob({ base: './src/content/blog', pattern: '**/*.md' }),
  schema: ({ image }) =>
    z.object({
      titulo: z.string().max(120),
      resumo: z.string().max(240).describe('Aparece no cartão, no Google e nas redes sociais'),
      data: z.coerce.date(),
      atualizado: opcional(z.coerce.date()),
      capa: z.preprocess(caminhoDoPainel, image()),
      capaAlt: z.string(),
      categoria: z.string().default('Energia solar'),
      autor: z.string().default('Romasol Engenharia'),
      rascunho: z.boolean().default(false),
      seoTitulo: opcional(z.string().max(70)),
    }),
});

const url = opcional(z.url());

const configuracoes = defineCollection({
  loader: glob({ base: './src/content', pattern: 'configuracoes.json' }),
  schema: z.object({
    descricao: z.string().describe('Descrição padrão do site (Google)'),
    whatsapp: z.object({
      numero: z.string().regex(/^\d{12,13}$/, 'Só números: 55 + DDD + número'),
      mensagem: opcional(z.string()),
    }),
    telefone: z.string(),
    email: opcional(z.email()),
    endereco: z.object({
      logradouro: z.string(),
      bairro: z.string(),
      cidade: z.string(),
      uf: z.string().length(2),
      cep: z.string(),
      mapa: url,
    }),
    redes: z.object({ instagram: url, linkedin: url, youtube: url, facebook: url }),
  }),
});

/** Páginas de produto que mostram a grade de kits (o painel oferece as mesmas opções). */
export const PAGINAS_COM_KITS = ['kits-para-energia-solar', 'sistema-solar-hibrido', 'sistema-solar-off-grid'] as const;

const kits = defineCollection({
  loader: glob({ base: './src/content/kits', pattern: '**/*.json' }),
  schema: ({ image }) =>
    z.object({
      titulo: z.string().max(80),
      descricao: z.string().max(400),
      imagem: z.preprocess(caminhoDoPainel, image()),
      imagemAlt: z.string(),
      paginas: z.array(z.enum(PAGINAS_COM_KITS)).min(1),
      ordem: z.number().default(0),
      publicado: z.boolean().default(true),
    }),
});

const categorias_modelos = defineCollection({
  loader: file('./src/content/categorias-modelos.json'),
  schema: z.object({
    id: z.string(),
    rotulo: z.string().max(40),
    publicado: z.boolean().default(true),
  }),
});

const modelos = defineCollection({
  loader: glob({ base: './src/content/modelos', pattern: '**/*.json' }),
  schema: ({ image }) =>
    z.object({
      titulo: z.string().max(60),
      imagem: z.preprocess(caminhoDoPainel, image()),
      imagemAlt: z.string(),
      etiqueta: z.string().max(14).default('Elétrico'),
      categoria: z.string().min(1),
      velocidade: z.string().max(14),
      carga: z.string().max(14),
      potencia: z.string().max(10),
      autonomia: z.string().max(10),
      /** PDF da ficha técnica (link "Downloads"), em public/arquivos/modelos */
      ficha: opcional(z.string()),
      ordem: z.number().default(0),
      publicado: z.boolean().default(true),
    }),
});

const projetos = defineCollection({
  loader: glob({ base: './src/content/projetos', pattern: '**/*.json' }),
  schema: ({ image }) =>
    z.object({
      nome: z.string().max(60),
      tipo: z.string().max(30).default('Rural'),
      potencia: z.string().max(30),
      imagem: z.preprocess(caminhoDoPainel, image()),
      imagemAlt: z.string().default(''),
      ajusteMobile: z.enum(['cover', 'fill']).default('cover'),
      ordem: z.number().default(0),
      publicado: z.boolean().default(true),
    }),
});

const categorias_blog = defineCollection({
  loader: file('./src/content/categorias-blog.json'),
  schema: z.object({
    id: z.string(),
    rotulo: z.string().max(40),
  }),
});

const tipos_projetos = defineCollection({
  loader: file('./src/content/tipos-projetos.json'),
  schema: z.object({
    id: z.string(),
    rotulo: z.string().max(30),
  }),
});

const avaliacoes = defineCollection({
  loader: file('./src/content/avaliacoes.json'),
  schema: ({ image }) =>
    z.object({
      id: z.string(),
      nome: z.string().max(100),
      info: z.string().max(80).default('1 avaliação'),
      texto: z.string().max(600),
      foto: z.preprocess(caminhoDoPainelRaiz, image()),
      publicado: z.boolean().default(true),
    }),
});

export const collections = {
  blog,
  categorias_blog,
  configuracoes,
  kits,
  categorias_modelos,
  modelos,
  projetos,
  tipos_projetos,
  avaliacoes,
};
