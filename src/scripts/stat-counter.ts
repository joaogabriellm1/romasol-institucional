const formatMetric = (value: number) =>
  `+${new Intl.NumberFormat("pt-BR").format(value)}`;

const counters = document.querySelectorAll<HTMLElement>("[data-stat-counter]");

if (!window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
  const observer = new IntersectionObserver(
    (entries) =>
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        const counter = entry.target as HTMLElement;
        const target = Number(counter.dataset.statCounter);
        const start = performance.now();
        const duration = 2000;

        const update = (time: number) => {
          const progress = Math.min((time - start) / duration, 1);
          const eased = 1 - (1 - progress) ** 4;
          counter.textContent = formatMetric(Math.round(target * eased));
          if (progress < 1) requestAnimationFrame(update);
        };

        requestAnimationFrame(update);
        observer.unobserve(counter);
      }),
    { threshold: 0.45 },
  );
  counters.forEach((counter) => observer.observe(counter));
}
