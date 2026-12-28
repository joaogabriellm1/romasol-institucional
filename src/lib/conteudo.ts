/**
 * Acesso ao conteúdo do painel (src/content) e formatação de contatos e datas.
 */
import { getCollection, getEntry, type CollectionEntry } from 'astro:content';
import { SITE } from '@/config/site';

export type Post = CollectionEntry<'blog'>;

export async function getConfiguracoes() {
  const entrada = await getEntry('configuracoes', 'configuracoes');
  if (!entrada) throw new Error('src/content/configuracoes.json não encontrado.');
  return entrada.data;
}

/** Posts publicados, do mais novo para o mais antigo. Rascunhos só aparecem no `npm run dev`. */
export async function getPosts(): Promise<Post[]> {
  const posts = await getCollection('blog', ({ data }) => import.meta.env.DEV || !data.rascunho);
  return posts.sort((a, b) => b.data.data.getTime() - a.data.data.getTime());
}

/** Kits publicados de uma página de produto, na ordem definida no painel. */
export async function getKits(pagina: string) {
  const kits = await getCollection('kits', ({ data }) => data.publicado && (data.paginas as string[]).includes(pagina));
  return kits.sort((a, b) => a.data.ordem - b.data.ordem || a.data.titulo.localeCompare(b.data.titulo, 'pt-BR'));
}

/** Modelos de veículos elétricos publicados (página Bicicletas Elétricas), na ordem do painel. */
export async function getModelos() {
  const modelos = await getCollection('modelos', ({ data }) => data.publicado);
  return modelos.sort((a, b) => a.data.ordem - b.data.ordem || a.data.titulo.localeCompare(b.data.titulo, 'pt-BR'));
}

/** Categorias de veículos elétricos publicadas, na ordem do painel. */
export async function getCategoriasModelos() {
  return getCollection('categorias_modelos', ({ data }) => data.publicado);
}

/** Projetos publicados, na ordem do painel. */
export async function getProjetos() {
  const projetos = await getCollection('projetos', ({ data }) => data.publicado);
  return projetos.sort((a, b) => a.data.ordem - b.data.ordem || a.data.nome.localeCompare(b.data.nome, 'pt-BR'));
}

/** Avaliações de clientes publicadas, na ordem do painel. */
export async function getAvaliacoes() {
  return getCollection('avaliacoes', ({ data }) => data.publicado);
}

/** "Energia solar" → "energia-solar" (usado no filtro por categoria). */
export function slugificar(texto: string): string {
  return texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
}

// ---------- contatos ----------

export function linkWhatsapp(numero: string, mensagem?: string): string {
  const texto = mensagem?.trim() ? `?text=${encodeURIComponent(mensagem.trim())}` : '';
  return `https://wa.me/${numero.replace(/\D/g, '')}${texto}`;
}

/** "5534997783777" → "(34) 9 9778-3777" */
export function formatarCelular(numero: string): string {
  const d = numero.replace(/\D/g, '').replace(/^55/, '');
  return d.length === 11 ? `(${d.slice(0, 2)}) ${d[2]} ${d.slice(3, 7)}-${d.slice(7)}` : numero;
}

/** "(34) 3227-3777" → "tel:+553432273777" */
export function linkTelefone(telefone: string): string {
  const d = telefone.replace(/\D/g, '');
  return `tel:+${d.startsWith('55') ? d : `55${d}`}`;
}

// ---------- datas (sempre no fuso de Uberlândia) ----------

const formatoData = new Intl.DateTimeFormat(SITE.idioma, { timeZone: SITE.fuso, day: '2-digit', month: '2-digit', year: 'numeric' });
const formatoHora = new Intl.DateTimeFormat(SITE.idioma, { timeZone: SITE.fuso, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' });
const formatoExtenso = new Intl.DateTimeFormat(SITE.idioma, { timeZone: SITE.fuso, day: 'numeric', month: 'long', year: 'numeric' });

export const formatarData = (data: Date) => formatoData.format(data);
export const formatarHora = (data: Date) => formatoHora.format(data).replace(':', 'h');
/** 12 de agosto de 2026 */
export const formatarDataExtenso = (data: Date) => formatoExtenso.format(data);

/** Tempo de leitura estimado (200 palavras por minuto). */
export function tempoDeLeitura(markdown: string): number {
  return Math.max(1, Math.ceil(markdown.split(/\s+/).filter(Boolean).length / 200));
}
