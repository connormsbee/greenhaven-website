# Green Haven blog: how posts work

Posts live in `src/posts/` as `YYYY-MM-DD-short-name.md`. `python3 _tools/build.py` turns each one into `/blog/<slug>/`, rebuilds the `/blog/` index, the homepage "From the blog" cards (`{{LATEST_POSTS:3}}`) and `sitemap.xml`. Pushing to `main` deploys to Hostinger; then clear the Hostinger cache (hosting_cache_clear, domain greenhavenoutdoor.com).

## File format

```
<!--{
 "slug": "url-name-for-the-post",
 "title": "Headline Shown on the Page",
 "seo_title": "Optional <60 char title for Google | Green Haven",
 "description": "1–2 sentence summary, ~150 characters. Used on cards and in Google.",
 "date": "YYYY-MM-DD",
 "category": "Hardscape Care | Planning & Design | Lawn & Garden | Seasonal Checklist | Ideas & Trends",
 "image": "/img/<existing-or-new>.webp",
 "image_alt": "Plain description of the photo",
 "draft": true,
 "faq_title": "Optional",
 "faqs": [["Question?", "Answer."]]
}-->
Markdown body. Use ## for sections, lists, tables, > for tip boxes.
```

`"draft": true` keeps a post off the site. Remove it (or set false) to publish.

## Writing rules

- Audience: homeowners in Collegeville, Trappe and Montgomery County, PA. Plain language, practical, 700–1,200 words.
- Types: how-to, best practices, seasonal checklists, project ideas, landscaping news/trends.
- Timely: match the season in southeastern PA (snow and hardscape care in winter, spring cleanups and planning, summer lawn/watering, fall cleanups and planting).
- Only state facts about Green Haven that are already on the site or in `llms.txt` (e.g. Techo-Bloc and Unilock pavers, 8-inch minimum compacted base, 2-year hardscape warranty, no paver sealing, no irrigation, no fencing). Never invent prices, timelines, stats or promises.
- Outside facts (deicers, plant care, sizing, regulations) must come from a real source; link it in a short *Sources* line at the end.
- Link to 1–2 relevant service pages (e.g. /paver-patios/, /drainage-solutions/, /lawn-care/).
- No competitor bashing, no fake urgency, no emojis.
- Use a real Green Haven photo from `/img/`. Don't use stock or AI images.

## SEO checklist (every post)

1. **One target search phrase** a homeowner would actually type (e.g. "how to protect pavers in winter", "when to aerate lawn in PA"). Put it in the slug, the title, the first paragraph, one `##` heading and the image alt text, naturally, not stuffed.
2. **`seo_title` ≤ 60 characters**, target phrase first, ending in `| Green Haven` (brand on every page helps people searching "Green Haven" find it).
3. **`description` 140–160 characters**, includes the target phrase and a reason to click.
4. **`keywords`**: 3–5 phrases, including one local one (e.g. "paver patio Collegeville PA", "lawn care Montgomery County PA").
5. **Local signal**: mention southeastern PA / Montgomery County once where it fits, and link 1 town page (e.g. /landscaping-collegeville-pa/, /landscaping-trappe-pa/).
6. **Internal links**: 1–2 service pages + 1 older blog post. Also add a link from one older related post to the new one (edit that older post's .md; this is the only allowed edit to an older post).
7. **FAQs**: 2–3 real questions people search; answers 1–3 sentences (these become Google FAQ data).
8. **Headings that answer questions** (`## When Should You…`, `## How to…`) and short paragraphs so Google can pull snippets.
9. **Real photo + honest alt text.** New photos from the "Green Haven Website Media" Drive folder (ID 10hoD2RzbD-kGyu7l8-8w_1Sx7bexrsBQ): convert to .webp, max 1600 px wide, ~75 quality, descriptive file name (e.g. `fall-leaf-cleanup-trappe-pa.webp`), saved in /img/.
10. The build handles the rest automatically: Article schema, FAQ schema, breadcrumbs, canonical, sitemap with lastmod, RSS feed (/blog/feed.xml), homepage "latest posts" and llms.txt.

## Seasonal calendar (southeastern PA) — what to write about

- **Dec–Feb:** snow and ice care for hardscapes, winter tree/shrub care, planning spring projects (patios, walls, renovations), design ideas, choosing pavers.
- **Mar–Apr:** spring cleanups, edging and mulch, pruning, first mowing tips, drainage after spring rain, planting.
- **May–Jun:** mowing height and watering, landscape lighting, outdoor living, plantings that handle summer heat, patio care.
- **Jul–Aug:** drought and heat stress, aeration and overseeding timing (early fall), planning fall projects.
- **Sep–Oct:** fall planting, aeration/overseeding, leaf cleanup, preparing beds for winter.
- **Nov:** final leaf cleanups, winterizing, snow-service prep, end-of-year project planning.
Write for what homeowners will face in the next 2–4 weeks.
