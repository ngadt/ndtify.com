import { esc } from '../site.mjs';

export function projectCard(p, { headingLevel = 3 } = {}) {
  const h = `h${headingLevel}`;
  return `          <article class="product work-card reveal">
            <a href="/work/${p.slug}/" class="product-media" tabindex="-1" aria-hidden="true">
              <img src="${p.image.sm}" width="720" height="450" loading="lazy" alt="">
              <span class="badge">${esc(p.category)}</span>
            </a>
            <div class="product-body">
              <p class="work-meta">${esc(p.industry)} · ${esc(p.location)}</p>
              <${h}><a href="/work/${p.slug}/">${esc(p.name)}</a></${h}>
              <p>${esc(p.summary)}</p>
              <div class="product-foot">
                <span class="work-domain">${esc(p.domain)}</span>
                <a href="/work/${p.slug}/" class="link-arrow" aria-label="Read the ${esc(p.name)} case study">Case study →</a>
              </div>
            </div>
          </article>`;
}
