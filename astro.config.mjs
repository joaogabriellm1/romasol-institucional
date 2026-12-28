// @ts-check
import { defineConfig } from 'astro/config';
import sitemap from '@astrojs/sitemap';
import tailwindcss from '@tailwindcss/vite';
import icon from 'astro-icon';
import { paginaPendente } from './src/config/site.ts';

export default defineConfig({
  // URL pública do site: usada em canonical, Open Graph, sitemap e RSS.
  site: 'https://romasolengenharia.com.br',
  base: '/',
  trailingSlash: 'ignore',
  integrations: [
    icon(),
    sitemap({
      // fora do sitemap: painel do CMS, a confirmação do formulário e páginas ainda não implementadas
      filter: (pagina) => {
        const caminho = new URL(pagina).pathname;
        return !caminho.startsWith('/admin') && !/\/obrigado\/?$/.test(caminho) && !paginaPendente(caminho);
      },
    }),
  ],
  // Pré-carrega a página de destino quando o link entra na tela ou recebe o cursor (navegação quase instantânea).
  prefetch: { prefetchAll: true, defaultStrategy: 'hover' },
  build: { inlineStylesheets: 'auto' },
  vite: { plugins: [tailwindcss()] },
});
