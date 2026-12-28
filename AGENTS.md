## Development

When starting the dev server, use background mode:

```
astro dev --background
```

Manage the background server with `astro dev stop`, `astro dev status`, and `astro dev logs`.

## Documentation

Full documentation: https://docs.astro.build

Consult these guides before working on related tasks:

- [Adding pages, dynamic routes, or middleware](https://docs.astro.build/en/guides/routing/)
- [Working with Astro components](https://docs.astro.build/en/basics/astro-components/)
- [Using React, Vue, Svelte, or other framework components](https://docs.astro.build/en/guides/framework-components/)
- [Adding or managing content](https://docs.astro.build/en/guides/content-collections/)
- [Adding styles or using Tailwind](https://docs.astro.build/en/guides/styling/)
- [Supporting multiple languages](https://docs.astro.build/en/guides/internationalization/)

## Projeto Romasol

Leia `README.md` antes de implementar. Resumo das regras:

- Fidelidade ao Figma: valores vêm de `docs/figma/telas/*.md` (spec por tela) e `docs/conteudo/*.md` (textos). Não invente medidas.
- Medidas da seção num objeto `v` com `fluido(mobile, desktop)`, aplicadas com `style={varsCss(v)}` e usadas no `<style>` como `var(--nome)`. Cores e raios de `src/styles/tokens.css`.
- Mobile do Figma = 480 px, desktop = 1920 px, breakpoint de layout = 1024 px.
- Imports com o alias `@/` (`@/components/ui/Botao.astro`, `@/lib/fluido`).
- Imagens de página só com `<Imagem>` (`@/components/ui/Imagem.astro`, gera apenas WebP), a partir de `src/assets/imagens` (as do painel em `src/assets/blog`). O Astro/Sharp otimiza diretamente no build, sem pré-processamento Python. Declare `widths` e `sizes` conforme o CSS; use `tamanhoColuna()` de `@/lib/imagens` nas colunas fluidas. `proporcao` só para caixas de proporção fixa. Ícones com `<Icone>`, vetores com `<Vetor>`.
- Seções compartilhadas recebem a variante por prop (`variante`, `modo`); não dependem de `src/data/paginas.json`, que só alimenta as seções `<Pendente>`.
- Contatos, endereço e redes vêm do painel (`getConfiguracoes()` em `@/lib/conteudo`), nunca escritos à mão nos componentes.
- Ao terminar uma página, remova-a de `PAGINAS_PENDENTES` (`src/config/site.ts`). Pendências e decisões abertas: `docs/pontos-de-atencao.md`.
- Antes de entregar: `npm run check` e `npm run build` sem erros.
