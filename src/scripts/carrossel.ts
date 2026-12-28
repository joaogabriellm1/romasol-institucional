/** Rolagem nativa e loop com elementos persistentes. Os dois layouts têm posições de largura uniforme. */
export function iniciarCarrossel(raiz: HTMLElement, { inicio = 0, miniaturas = false, autoplay = 0 } = {}) {
  const janela = raiz.querySelector<HTMLElement>('[data-carrossel-janela]')!;
  const trilho = raiz.querySelector<HTMLElement>('[data-carrossel-trilho]')!;
  const originais = [...trilho.children] as HTMLElement[];
  const anterior = raiz.querySelector<HTMLButtonElement>('[data-carrossel-anterior]')!;
  const proximo = raiz.querySelector<HTMLButtonElement>('[data-carrossel-proximo]')!;
  const status = raiz.querySelector<HTMLElement>('[data-carrossel-status]')!;
  const reduzido = matchMedia('(prefers-reduced-motion: reduce)');
  const desktop = matchMedia('(min-width: 1024px)');
  const total = originais.length;
  if (total < 2) {
    anterior.disabled = proximo.disabled = true;
    trilho.style.justifyContent = 'center';
    return;
  }

  type Card = { el: HTMLElement; corpo: HTMLElement | null; progresso: number; imagens: HTMLImageElement[] };
  let cards: Card[] = [];
  let buffer = 0, passo = 0, origem = 0, largura = 0, escalaMini = 1;
  let destino = 0, atual = inicio % total, frame = 0;
  let visivel = false, ponteiro = false;
  let fim: number | undefined, timer: number | undefined;
  const modulo = (valor: number) => ((valor % total) + total) % total;
  const posicao = (i: number) => origem + i * passo;
  const indice = () => Math.max(0, Math.min(cards.length - 1, Math.round((janela.scrollLeft - origem) / passo)));
  const instantaneo = (left: number) => janela.scrollTo({ left, behavior: 'instant' });
  const agendarFim = () => { clearTimeout(fim); fim = window.setTimeout(finalizar, 180); };
  const rolar = () => {
    janela.scrollTo({ left: posicao(destino), behavior: reduzido.matches || document.hidden ? 'instant' : 'smooth' });
    agendarFim();
  };
  const carregar = (card: Card) => {
    card.imagens.forEach((img) => { img.loading = 'eager'; void img.decode().catch(() => {}); });
    card.imagens = [];
  };

  const pintar = () => {
    frame = 0;
    if (!cards.length) return;
    const x = (janela.scrollLeft - origem) / passo;
    const centro = Math.abs(x - Math.round(x)) * passo < 2 ? Math.round(x) : x;
    const vizinhos = Math.ceil(largura / passo / 2) + 2;
    cards.forEach((card, i) => {
      const distancia = Math.abs(i - centro);
      if (miniaturas) {
        const escondido = distancia >= vizinhos && Math.abs(i - destino) >= vizinhos;
        if (card.el.hasAttribute('data-carrossel-escondido') !== escondido) card.el.toggleAttribute('data-carrossel-escondido', escondido);
      }
      const progresso = Math.round(Math.max(0, Math.min(1, distancia - (!miniaturas && desktop.matches ? 1 : 0))) * 1000) / 1000;
      if (card.progresso !== progresso) {
        card.progresso = progresso;
        if (miniaturas) {
          card.el.style.opacity = String(1 - .58 * progresso);
          card.corpo!.style.transform = `translateY(calc(var(--lTopo) * ${progresso})) scale(${1 - (1 - escalaMini) * progresso})`;
        } else card.el.style.setProperty('--carrossel-opacidade', String(1 - (desktop.matches ? .76 : .71) * progresso));
      }
      if (visivel && distancia < vizinhos) carregar(card);
    });
  };

  const anunciar = () => {
    cards.forEach(({ el }, i) => {
      const acessivel = Math.abs(i - destino) <= (!miniaturas && desktop.matches ? 1 : 0);
      el.inert = !miniaturas && !acessivel;
      el.setAttribute('aria-hidden', String(!acessivel));
    });
    status.textContent = `${miniaturas ? 'Depoimento' : 'Solução'} ${atual + 1} de ${total}`;
  };

  const finalizar = () => {
    clearTimeout(fim);
    if (ponteiro) return;
    if (janela.style.scrollSnapType === 'none' && Math.abs(janela.scrollLeft - posicao(destino)) > 2) return rolar();
    const i = indice();
    atual = modulo(i - buffer);
    destino = buffer + atual;
    if (i !== destino) instantaneo(posicao(destino));
    janela.style.scrollSnapType = '';
    pintar();
    anunciar();
  };

  const copiar = (card: HTMLElement) => {
    const clone = card.cloneNode(true) as HTMLElement;
    clone.setAttribute('data-carrossel-clone', '');
    clone.inert = true;
    clone.setAttribute('aria-hidden', 'true');
    for (const el of [clone, ...clone.querySelectorAll<HTMLElement>('[id], [data-ri]')]) {
      el.removeAttribute('id');
      el.removeAttribute('data-ri');
      el.style.removeProperty('--ri');
    }
    return clone;
  };

  const medir = () => {
    if (largura === janela.clientWidth) return;
    largura = janela.clientWidth;
    clearTimeout(fim);
    janela.style.scrollSnapType = '';
    trilho.querySelectorAll('[data-carrossel-clone]').forEach((c) => c.remove());
    const primeiro = originais[0].getBoundingClientRect();
    // Usar a distância total evita acumular arredondamentos de pixels nos cards fluidos.
    passo = (originais[total - 1].getBoundingClientRect().left - primeiro.left) / (total - 1);
    origem = Math.max(0, (primeiro.width - largura) / 2);
    if (miniaturas) {
      const corpo = originais[0].querySelector<HTMLElement>('.dep__corpo')!.offsetWidth;
      escalaMini = (2 * primeiro.width - corpo) / corpo;
    }
    buffer = Math.min(total, Math.ceil(largura / passo) + 1);
    trilho.prepend(...originais.slice(-buffer).map(copiar));
    trilho.append(...originais.slice(0, buffer).map(copiar));
    trilho.style.paddingInline = `${Math.max(0, (largura - primeiro.width) / 2)}px`;
    cards = [...trilho.children].map((el) => ({
      el: el as HTMLElement, corpo: el.querySelector<HTMLElement>('.dep__corpo'), progresso: -1,
      imagens: [...el.querySelectorAll<HTMLImageElement>('img[loading="lazy"]')],
    }));
    destino = buffer + atual;
    instantaneo(posicao(destino));
    pintar();
    anunciar();
  };

  const reiniciar = () => {
    clearInterval(timer);
    if (autoplay && visivel && !ponteiro && !reduzido.matches && !document.hidden && !raiz.matches(':hover, :focus-within')) {
      timer = window.setInterval(() => andar(1), autoplay);
    }
  };
  const andar = (direcao: number) => {
    medir();
    // Suspender o snap evita o cancelamento de scrollTo consecutivos no WebKit.
    janela.style.scrollSnapType = 'none';
    destino += direcao;
    if (destino < 0 || destino >= cards.length) {
      const volta = Math.sign(direcao) * total;
      const left = janela.scrollLeft - volta * passo;
      if (left >= posicao(0) && left <= posicao(cards.length - 1)) instantaneo(left);
      destino -= volta;
    }
    rolar();
    reiniciar();
  };
  const interromper = () => { medir(); janela.style.scrollSnapType = ''; destino = indice(); };

  anterior.addEventListener('click', () => andar(-1));
  proximo.addEventListener('click', () => andar(1));
  janela.addEventListener('scroll', () => {
    if (!frame) frame = requestAnimationFrame(pintar);
    agendarFim();
  }, { passive: true });
  janela.addEventListener('keydown', (evento) => {
    if (evento.target !== janela || !['ArrowLeft', 'ArrowRight'].includes(evento.key)) return;
    evento.preventDefault();
    andar(evento.key === 'ArrowLeft' ? -1 : 1);
  });
  janela.addEventListener('pointerdown', () => { interromper(); ponteiro = true; clearInterval(timer); });
  window.addEventListener('pointerup', () => {
    if (!ponteiro) return;
    ponteiro = false;
    agendarFim();
    reiniciar();
  });
  janela.addEventListener('pointercancel', () => { ponteiro = false; reiniciar(); });
  janela.addEventListener('wheel', interromper, { passive: true });
  janela.addEventListener('dragstart', (evento) => evento.preventDefault());
  if (miniaturas) janela.addEventListener('click', (evento) => {
    const el = (evento.target as HTMLElement).closest<HTMLElement>('.dep__cartao');
    if (el && !ponteiro) {
      const direcao = Math.sign(cards.findIndex((c) => c.el === el) - indice());
      if (direcao) andar(direcao);
    }
  });
  for (const evento of ['mouseenter', 'mouseleave', 'focusin', 'focusout']) raiz.addEventListener(evento, reiniciar);
  document.addEventListener('visibilitychange', reiniciar);
  reduzido.addEventListener('change', reiniciar);
  new ResizeObserver(() => { if (visivel) medir(); }).observe(janela);
  new IntersectionObserver(([entrada]) => {
    visivel = entrada.isIntersecting;
    if (visivel) {
      medir();
      if (!miniaturas) cards.filter(({ el }) => !el.hasAttribute('data-carrossel-clone')).forEach(carregar);
      pintar();
    }
    reiniciar();
  }).observe(raiz);
}
