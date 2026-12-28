/**
 * robots.txt gerado no build, com o endereço do sitemap a partir da URL do site (astro.config.mjs).
 */
import type { APIContext } from 'astro';

export function GET({ site }: APIContext) {
  const corpo = ['User-agent: *', 'Allow: /', 'Disallow: /admin/', '', `Sitemap: ${new URL('/sitemap-index.xml', site).href}`, ''].join('\n');
  return new Response(corpo, { headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
}
