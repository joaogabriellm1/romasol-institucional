/**
 * Feed RSS do blog: /blog/rss.xml (anunciado no <head> de todas as páginas).
 */
import rss from '@astrojs/rss';
import type { APIContext } from 'astro';
import { SITE } from '@/config/site';
import { getPosts } from '@/lib/conteudo';

export async function GET(context: APIContext) {
  const posts = await getPosts();
  return rss({
    title: `Blog | ${SITE.nome}`,
    description: 'Conteúdos para ajudar você a entender energia solar, armazenamento, economia e mobilidade elétrica.',
    site: context.site!,
    items: posts.map((post) => ({
      title: post.data.titulo,
      description: post.data.resumo,
      pubDate: post.data.data,
      link: `/blog/${post.id}/`,
      categories: [post.data.categoria],
    })),
    customData: `<language>${SITE.idioma}</language>`,
  });
}
