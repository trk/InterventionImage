# Aegean Voyages Real-World Example Pack (InterventionImage)

Production-ready PHP template snippets for **Aegean Voyages** (`aegeanvoyages.example`) demonstrating `InterventionImage` responsive `<picture>` rendering, WebP/AVIF variations, focal-point cropping, LQIP placeholders, dominant color theming, and perceptual duplicate detection.

## Files

- `responsive-yacht-hero.php`: Renders a responsive `<picture>` hero with `landscape` preset, eager LCP loading, watermarked gallery thumbnails, and delayed `.queue` inspection.
- `color-and-dedup-pipeline.php`: Extracts dominant hex colors, 6-swatch palettes, and `colorTheme()` tokens for yacht detail cards, plus `dhash` perceptual similarity checking to detect duplicate uploads.
