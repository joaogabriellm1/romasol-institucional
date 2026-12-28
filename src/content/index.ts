import site from "./site.json";
import hero from "./sections/hero.json";
import stats from "./sections/stats.json";
import features from "./sections/features.json";
import partner from "./sections/partner.json";
import media from "./sections/media.json";
import contact from "./sections/contact.json";
import closingCta from "./sections/closing-cta.json";
import footer from "./sections/footer.json";
import estimator from "./sections/estimator.json";

export const pageContent = {
  site,
  hero,
  stats,
  features,
  partner,
  media,
  contact,
  closingCta,
  footer,
  estimator,
} as const;

export type SiteContent = typeof site;
export type HeroContent = typeof hero;
export type StatsContent = typeof stats;
export type FeaturesContent = typeof features;
export type PartnerContent = typeof partner;
export type MediaContent = typeof media;
export type ContactContent = typeof contact;
export type ClosingCtaContent = typeof closingCta;
export type FooterContent = typeof footer;
export type EstimatorContent = typeof estimator;
