import type { ImageMetadata } from "astro";

const imageModules = import.meta.glob<{ default: ImageMetadata }>(
  "../assets/images/*.{png,jpg,jpeg,webp,avif,svg}",
  { eager: true },
);

export const getImage = (filename: string): ImageMetadata => {
  const image = imageModules[`../assets/images/${filename}`]?.default;
  if (!image) throw new Error(`Imagem não encontrada: ${filename}`);
  return image;
};
