# Romasol Engenharia: site institucional

Site em Astro que reproduz o protótipo do Figma "Romasol - Institucional", com blog editável por painel (Sveltia CMS).

```sh
npm install
npm run dev      # http://localhost:4321  (painel em http://localhost:4321/admin/)
npm run check    # verificação de tipos e do conteúdo
npm run build    # gera dist/ (site estático)
```

## Estado atual

| Página | Estado |
|---|---|
| Início, Soluções e Produtos, Projetos, Sobre, Energia Solar (residencial), Kits de Energia Solar, Sistema Solar Híbrido, Sistema Solar Off-Grid, BESS - Armazenamento de Energia, Carregadores para Veículos Elétricos, Monitoramento de Energia, Bicicletas Elétricas, Contato, Trabalhe Conosco | prontas, fiéis ao Figma (alturas iguais ao pixel em 480 e 1920 px) |
| Blog (lista) | pronta, fiel ao Figma; posts vêm do painel |
| Post do blog, 404 | prontas (o Figma não tem essas telas: seguem a linguagem visual do site) |
| 6 páginas de produto, Landing | pendentes: mostram `<Pendente>` com a altura de cada seção no Figma, ficam com `noindex` e fora do sitemap |

## Estrutura

```
src/
  config/site.ts           nome do site, menu, links do rodapé, páginas pendentes (dados fixos)
  content.config.ts        schema do conteúdo do painel (valida tudo no build)
  content/
    blog/*.md              posts (um arquivo por post; criados pelo painel)
    categorias-blog.json   categorias dos posts do blog (arquivo único; editado pelo painel)
    configuracoes.json     WhatsApp, telefone, endereço e redes sociais (editado pelo painel)
    kits/*.json            modelos de kit das páginas de produto (um arquivo por kit; editados pelo painel)
    categorias-modelos.json categorias/abas de veículos elétricos (arquivo único; editado pelo painel)
    modelos/*.json         modelos de veículos elétricos (editados pelo painel)
    projetos/*.json        projetos instalados na Home e página Projetos (editados pelo painel)
    tipos-projetos.json    tipos de instalação dos projetos (arquivo único; editado pelo painel)
    avaliacoes.json        avaliações de clientes no carrossel (arquivo único; editado pelo painel)
  lib/
    fluido.ts              fluido(mobile, desktop): clamp() exato nas duas pranchetas do Figma
    css.ts                 varsCss({...}): objeto de medidas → variáveis CSS no style=""
    conteudo.ts            leitura do painel, posts, links de WhatsApp/telefone, datas no fuso de Uberlândia
    figma.ts               tipo SecaoFigma (só para as seções pendentes)
  layouts/BaseLayout.astro <head>, cabeçalho, rodapé, WhatsApp, link "pular para o conteúdo"
  components/
    seo/Seo.astro          title, description, canonical, robots, Open Graph, JSON-LD
    layout/                Cabecalho, Rodape, WhatsAppFlutuante
    secoes/<página>/       uma seção por arquivo, na ordem da página; compartilhadas/ = usadas em mais de uma página
    blog/                  CartaoPost, GradePosts, Compartilhar
    ui/                    Imagem, Botao, Seta, Simulador, CartaoServico, Icone, Vetor, Pendente
  pages/
    blog/index.astro       lista do blog
    blog/[slug].astro      página de cada post
    blog/rss.xml.ts        feed RSS
    robots.txt.ts, 404.astro, admin/index.astro (painel)
  styles/                  tokens.css, fontes.css, global.css (+ tipografia.css, só referência)
  assets/
    imagens/               imagens do Figma (otimizadas no build)
    blog/                  imagens enviadas pelo painel
    svg/, icones/          vetores e ícones extraídos do Figma
  data/                    paginas.json e figma/*.json: dados extraídos do Figma (usados pelas seções pendentes e pelos scripts)
public/
  admin/config.yml         configuração do painel
  fonts/satoshi/           Satoshi + licença
  og-image.jpg, favicon.*, apple-touch-icon.png, site.webmanifest, _headers
docs/                      specs do Figma, textos, decisões (ver docs/pontos-de-atencao.md)
scripts/figma/             scripts de extração do .fig (LEIA-ME.md)
```

## Como uma seção é escrita

Todas as seções seguem o mesmo padrão:

```astro
---
const v = { topo: fluido(43, 111), tFs: fluido(25, 40) };   // medidas do Figma: [mobile 480, desktop 1920]
---
<section class="exemplo" style={varsCss(v)}>…</section>
<style>
  .exemplo { padding-top: var(--topo); font-size: var(--tFs); }
  @media (min-width: 1024px) { /* layout de desktop */ }
</style>
```

- O comentário no topo de cada componente diz de quais nós do Figma ele vem e explica as decisões que não são óbvias.
- Seções usadas em mais de uma página recebem a variante por prop: `<HeroPagina variante="sobre" />`, `<Servicos modo="grade" />`, `<ProjetosGaleria variante="projetos" />`.
- Para implementar uma seção pendente: abra a spec em `docs/figma/telas/`, troque o `<Pendente>` pelo HTML e compare com o Figma em 480 e 1920 px. Quando a página inteira estiver pronta, tire-a de `PAGINAS_PENDENTES` em `src/config/site.ts`.

Regras de layout: mobile do Figma = 480 px, desktop = 1920 px, breakpoint de layout = 1024 px, margem `var(--margem)` (35 → 240 px), conteúdo de 1440 px.

## Painel de conteúdo (Sveltia CMS)

O painel fica em `/admin/` e grava direto no repositório do GitHub: cada edição vira um commit, e o deploy automático publica o site.

O que dá para editar:
- **Blog**: criar, editar e despublicar posts (título, resumo, data e hora, categoria, capa, texto em Markdown, rascunho).
- **Kits de energia solar**: foto, título e descrição de cada modelo, em quais páginas aparece (Kits, Híbrido, Off-Grid), a ordem e se está visível.
- **Modelos de veículos elétricos** (página Bicicletas Elétricas): foto, nome, etiqueta, aba, velocidade, carga, potência, autonomia, ficha técnica em PDF (opcional), a ordem e se está visível.
- **Configurações**: WhatsApp (botão flutuante, página Sobre, posts), telefone, e-mail, endereço e redes sociais (cabeçalho e rodapé).

Para ativar:
1. Em `public/admin/config.yml`, troque `repo` (`dono/repositorio`), `branch` e `site_url`. Em `astro.config.mjs`, confira `site`.
2. No GitHub, crie um *fine-grained token* só para esse repositório, com permissão **Contents: Read and write** e **Metadata: Read**.
3. Abra `/admin/`, escolha "Entrar com token" e cole o token.

Ao mudar um campo no painel, mude também o schema em `src/content.config.ts` (e o contrário): o build valida cada post e falha com uma mensagem clara se algo estiver fora do formato.

Imagens: o painel grava caminhos como `/src/assets/blog/foto.jpg`; o schema converte para caminho relativo e o Astro gera as versões otimizadas (WebP em vários tamanhos). Envie a foto original, sem recortar.

## Formulários e ambiente compartilhado com a LP

O institucional fica em `/` e a LP em `/energia-solar/`, dentro da mesma `www`.
As APIs ficam separadas: `/api/` para o institucional e `/energia-solar/api/` para
a LP. Ambas leem o mesmo `private/.env`, fora de `www`; o deploy não altera esse arquivo.

| Formulário | E-mail de destino | CRM |
|---|---|---|
| Simulador e formulários comerciais da LP | `LEAD_NOTIFICATION_EMAIL` | `SOLARZ_PIPELINE_ID` |
| Contato do institucional | `LEAD_NOTIFICATION_EMAIL` | `SOLARZ_PIPELINE_ID` |
| Newsletter do blog (somente e-mail) | `LEAD_NOTIFICATION_EMAIL` | Não |
| Trabalhe Conosco, com currículo anexado | `CURRICULO_NOTIFICATION_EMAIL` | Não |

No `.env` compartilhado do servidor, acrescente:

```dotenv
CURRICULO_NOTIFICATION_EMAIL="rh@romasolengenharia.com.br"
```

Não existe fallback dos currículos para o comercial. A antiga variável
`CONTATO_NOTIFICATION_EMAIL` não é usada. `LEAD_FROM_EMAIL` continua como remetente
comum. O envio ao CRM usa as mesmas configurações e a busca/reutilização de contatos
da LP. Se o CRM falhar mas o e-mail for aceito, o contato é recebido e a equipe é
avisada de que deve registrar o negócio manualmente. `LEAD_EMAIL_ONLY=true` é um
modo de teste que desativa o CRM; deixe ausente ou `false` para publicar os leads.

Contato, RH e newsletter usam `public/api/contato.php`; o simulador usa
`public/api/lead.php`. A newsletter registra a solicitação por e-mail; não mantém
uma lista de assinantes nem envia campanhas automaticamente. Não depende mais de
um serviço externo configurado no painel.

O PHP precisa aceitar anexos de 5 MB (`upload_max_filesize` ≥ 5M, `post_max_size` ≥ 6M).
O diretório privado precisa estar liberado no `open_basedir` do PHP web. Nenhum teste
local dispara e-mail real ou cria leads no CRM.

## Deploy sem interferir na LP

O workflow `.github/workflows/astro-ssg-ci-cd.yml` usa a mesma publicação incremental
da LP: sobrescreve apenas os caminhos presentes no pacote e preserva os demais,
inclusive `www/energia-solar/`. O pacote do institucional é rejeitado se contiver
essa pasta reservada. Em caso de falha, só os arquivos afetados pela tentativa são
restaurados; não há limpeza integral da `www`.

Configure os secrets `SERVER_HOST`, `SERVER_USER` e `SERVER_SSH_KEY`. A variável
Configure `SERVER_WWW_DIR` com o caminho atual da `www` da aplicação.
Sem essa variável, o workflow só usa a descoberta automática quando
houver uma única `*.configr.cloud/www` na conta. Com mais de uma, configure
`SERVER_WWW_DIR` explicitamente com o mesmo caminho absoluto usado pela LP.
Falhas informam a etapa e, para conflitos de arquivos, o caminho afetado.
`SERVER_SITE_URL` deve conter apenas a origem da aplicação (sem `/energia-solar/`).
Se não estiver definida, o workflow usa `site` do `astro.config.mjs`. Remova ou
atualize qualquer valor antigo dessa variável após mudar a aplicação de servidor.
Um `404` na verificação PHP indica que a URL não encontrou o arquivo temporário:
confira domínio, virtual host e rewrites antes de alterar o `.env` ou `open_basedir`.
O `base` é lido de `astro.config.mjs`: `/` neste projeto e `/energia-solar/` na LP.
O build não baixa nem executa arquivos `.env` do servidor. O deploy verifica a leitura
do ambiente no PHP web e não requer reiniciar o servidor.

Valide com `npm run check`, `npm test`, `npm run build` e, com PHP no PATH,
`bash tests/deploy.test.sh`.

## SEO e desempenho

- Cada página tem título, descrição, canonical, Open Graph e JSON-LD (LocalBusiness com endereço e telefones do painel; BlogPosting e BreadcrumbList nos posts).
- `sitemap-index.xml` (sem o painel e sem páginas pendentes), `robots.txt`, feed RSS em `/blog/rss.xml`, página 404.
- Imagens de página: use sempre `<Imagem>` (`src/components/ui/Imagem.astro`). Ele gera somente **WebP**, com `srcset`/`sizes`, qualidade 75 por padrão e fallback na maior largura solicitada. Não gera larguras acima da resolução da origem. Logos usam qualidade 90; fundos decorativos atenuados usam 65–70. JPG/PNG de metadados sociais são independentes das imagens de página.
- Declare `widths` conforme a largura exibida e a densidade da tela: normalmente três candidatos para cartões/fotos e quatro para heroes. `sizes` acompanha o CSS fluido e o breakpoint de 1024 px; `tamanhoColuna()` em `src/lib/imagens.ts` reproduz a largura útil do container. Use `proporcao` para recortar no build apenas imagens cuja caixa tem proporção fixa em todos os breakpoints. Fotos diferentes para mobile e desktop continuam em um único `<picture>`.
- Coloque novas imagens diretamente em `src/assets/imagens` (ou `src/assets/blog` para o painel). A conversão, o redimensionamento e os recortes são feitos pelo Astro/Sharp no build, sem etapa Python. Os arquivos atuais incluem origens já reduzidas; aumentar a saída não recupera seus detalhes. O painel continua limitando uploads ao lado maior de 2400 px, em WebP.
- Use `loading="eager"` nas imagens do primeiro quadro e `fetchpriority="high"` na imagem principal; as demais usam lazy loading. O cache em `node_modules/.astro/assets` é preservado entre builds locais e pelo workflow, restaurado após `npm ci`.
- Só a Satoshi é carregada em todas as páginas (dois pesos com preload); Advent Pro só no subconjunto latino, para o detalhe do vídeo.
- JavaScript mínimo, sem frameworks: cabeçalho, carrossel, simulador, FAQ e filtros do blog são scripts pequenos.
- Os carrosséis de serviços e depoimentos usam `src/scripts/carrossel.ts`: rolagem horizontal nativa com encaixe por card, botões e cópias nas extremidades para o loop infinito. A navegação não recria cards nem imagens. A entrada da seção continua em `BaseLayout`; os vizinhos são decodificados antecipadamente. Depoimentos avançam a cada 7 segundos, com pausa por interação, foco, página oculta e preferência por movimento reduzido.
- `public/_headers` define cache longo para arquivos com hash (Cloudflare Pages e Netlify leem esse arquivo).

## Origem dos dados do Figma

Tudo em `docs/figma`, nos tokens e em `src/data` foi extraído do `.fig` (cópia local em `../Romasol - Institucional (Copy).fig`). Os scripts estão em `scripts/figma/` (ordem e dependências em `scripts/figma/LEIA-ME.md`); eles não sobrescrevem páginas nem componentes já implementados.
