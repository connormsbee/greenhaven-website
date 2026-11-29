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
