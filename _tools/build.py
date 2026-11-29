"""Builds the Green Haven site: src/pages/*.html -> finished pages at the site root.

Each page file starts with a JSON front-matter comment <!--{...}--> holding:
  path, title, description, image, hero_preload (optional),
  breadcrumbs [[name, path], ...] (optional), service {name, type, description} (optional),
  faq_title, faqs [[question, answer], ...] (optional)
The body may contain {{FAQ}} to place the FAQ section; otherwise it goes before the quote form.
Run:  python3 _tools/build.py
"""
import html
import json
import pathlib
import re

ROOT = pathlib.Path(__file__).resolve().parent.parent
SRC = ROOT / "src"
SITE = "https://greenhavenoutdoor.com"

header = (SRC / "header.html").read_text()
footer = (SRC / "footer.html").read_text()
quote = (SRC / "quote.html").read_text()
business = json.loads((SRC / "business.json").read_text())
import hashlib
ASSETS = {a: hashlib.md5((ROOT / a).read_bytes()).hexdigest()[:8]
          for a in ("css/site.css", "js/chat.js", "js/service-map.js") if (ROOT / a).exists()}
REV = json.loads((SRC / "reviews.json").read_text())
business["aggregateRating"] = {"@type": "AggregateRating", "ratingValue": str(REV["rating"]), "reviewCount": REV["total"], "bestRating": "5"}
business["sameAs"] = ["https://www.facebook.com/greenhavenoc", "https://www.instagram.com/greenhavenoutdoor/", REV["google_url"], "https://perkiomenvalleychamber.org/member-directory/green-haven-outdoor-care-llc/"]


def review_cards(n, tag=None):
    rows = [r for r in REV["reviews"] if not tag or tag in r["tags"]]
    if len(rows) < 2:
        rows = REV["reviews"]
    cards = []
    for r in rows[:n]:
        t = html.escape(r["text"])
        if len(t) > 420:
            t = t[:400].rsplit(" ", 1)[0] + "…"
        cards.append(f'<article class="rv"><div class="stars" aria-label="5 out of 5 stars">★★★★★</div><p>{t}</p>'
                     f'<div class="rv-by"><span class="av" aria-hidden="true">{html.escape(r["name"][0])}</span><span>{html.escape(r["name"])}<small>Google review</small></span></div></article>')
    return "\n".join(cards)


def reviews_block(n, tag=None, title="What Our Customers Say"):
    return f"""<section class="band sand" id="reviews"><div class="wrap">
  <span class="eyebrow">Reviews</span>
  <h2>{title}</h2>
  <div class="rv-top"><span class="rv-score"><span class="g" aria-hidden="true">G</span><span class="stars">★★★★★</span> {REV["rating"]:.1f} from {REV["total"]} Google reviews</span></div>
  <div class="rv-grid">{review_cards(n, tag)}</div>
  <div class="rv-more"><a class="btn btn-quote" href="#quote">Get a Free Quote</a><a class="more" href="/reviews/">Read more reviews →</a></div>
</div></section>
"""


BA = json.loads((SRC / "beforeafter.json").read_text())


def ba_block(keys):
    out = []
    for k in keys:
        b = BA[k.strip()]
        fig = lambda side, lab: (f'<figure><img src="/img/{b[side][0]}.webp" alt="{b[side][1]}" loading="lazy">'
                                 f'<span class="ba-tag ba-{side}">{lab}</span></figure>')
        out.append(f'<div class="ba"><div class="ba-pair">{fig("before", "Before")}{fig("after", "After")}</div>'
                   f'<p><b>{b["title"]}</b> {b["note"]}</p></div>')
    return '<div class="ba-list' + (' ba-2' if len(keys) > 1 else '') + '">' + "".join(out) + '</div>'


def faq_html(title, faqs):
    items = "\n".join(
        f'    <details{" open" if i == 0 else ""}><summary>{q}</summary><p>{a}</p></details>'
        for i, (q, a) in enumerate(faqs)
    )
    return f"""<section class="band sand"><div class="wrap faq">
  <span class="eyebrow">Questions</span>
  <h2>{title}</h2>
  <div style="margin-top:24px">
{items}
  </div>
</div></section>
"""


def strip_tags(t):
    return html.unescape(re.sub(r"<[^>]+>", "", t))


def build(page):
    raw = page.read_text()
    raw = re.sub(r"^<!-- GENERATED[^\n]*-->\n", "", raw)
    m = re.match(r"<!--(.*?)-->\n", raw, re.S)
    fm = json.loads(m.group(1))
    body = raw[m.end():]
    url = SITE + fm["path"]
    image = SITE + fm["image"]

    graph = [business]
    if fm.get("breadcrumbs"):
        graph.append({
            "@type": "BreadcrumbList",
            "itemListElement": [
                {"@type": "ListItem", "position": i + 1, "name": n, "item": SITE + p}
                for i, (n, p) in enumerate(fm["breadcrumbs"])
            ],
        })
    if fm.get("service"):
        s = fm["service"]
        graph.append({
            "@type": "Service",
            "name": s["name"],
            "serviceType": s.get("type", s["name"]),
            "description": s["description"],
            "url": url,
            "image": image,
            "provider": {"@id": SITE + "/#business"},
            "areaServed": business["areaServed"],
        })
    faqs = fm.get("faqs") or []
    if faqs:
        graph.append({
            "@type": "FAQPage",
            "mainEntity": [
                {"@type": "Question", "name": strip_tags(q),
                 "acceptedAnswer": {"@type": "Answer", "text": strip_tags(a)}}
                for q, a in faqs
            ],
        })
    schema = json.dumps({"@context": "https://schema.org", "@graph": [
        {k: v for k, v in g.items() if k != "@context"} for g in graph]}, indent=1)

    faq_block = faq_html(fm.get("faq_title", "Frequently Asked Questions"), faqs) if faqs else ""
    def _rv(m):
        parts = m.group(1).split(":")
        n = int(parts[0]); tag = parts[1] if len(parts) > 1 and parts[1] else None
        title = parts[2] if len(parts) > 2 else "What Our Customers Say"
        return reviews_block(n, tag, title)
    body = re.sub(r"\{\{REVIEWS:([^}]*)\}\}", _rv, body)
    body = re.sub(r"\{\{BA:([^}]*)\}\}", lambda m: ba_block(m.group(1).split(",")), body)
    body = body.replace("{{ALL_REVIEWS}}", review_cards(999))
    body = body.replace("{{REVIEW_TOTAL}}", str(REV["total"])).replace("{{GOOGLE_URL}}", REV["google_url"])
    if "{{FAQ}}" in body:
        body = body.replace("{{FAQ}}", faq_block)
    else:
        body = body + faq_block

    crumbs = ""
    if fm.get("breadcrumbs") and fm["path"] != "/":
        parts = [f'<a href="{p}">{n}</a>' for n, p in fm["breadcrumbs"][:-1]]
        parts.append(f'<span aria-current="page">{fm["breadcrumbs"][-1][0]}</span>')
        crumbs = '<nav class="crumbs wrap" aria-label="Breadcrumb">' + " / ".join(parts) + "</nav>\n"

    preload = f'<link rel="preload" as="image" href="{fm["hero_preload"]}">\n' if fm.get("hero_preload") else ""
    t = html.escape(fm["title"], quote=True)
    d = html.escape(fm["description"], quote=True)
    out = f"""<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{t}</title>
<meta name="description" content="{d}">
<link rel="canonical" href="{url}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Green Haven Outdoor Care">
<meta property="og:title" content="{t}">
<meta property="og:description" content="{d}">
<meta property="og:image" content="{image}">
<meta property="og:url" content="{url}">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" type="image/png" href="/img/favicon.png">
<link rel="preload" href="/fonts/montserrat.ttf" as="font" type="font/ttf" crossorigin>
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@112,700..900&display=swap">
{preload}<link rel="stylesheet" href="/css/site.css">
<script type="application/ld+json">
{schema}
</script>
</head>
<body>

{header}<main>
{crumbs}{body}
{quote}
</main>
{footer}</body>
</html>
"""
    dest = ROOT / fm["path"].strip("/") / "index.html" if fm["path"] != "/" else ROOT / "index.html"
    dest.parent.mkdir(parents=True, exist_ok=True)
    for a in ASSETS:
        out = out.replace(f'"/{a}"', f'"/{a}?v={ASSETS[a]}"')
    dest.write_text(out)
    return fm["path"]


if __name__ == "__main__":
    built = [build(p) for p in sorted((SRC / "pages").glob("*.html"))]
    paths = sorted(built)
    sitemap = "".join(f"  <url><loc>{SITE}{p}</loc></url>\n" for p in paths)
    (ROOT / "sitemap.xml").write_text(
        '<?xml version="1.0" encoding="UTF-8"?>\n'
        '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' + sitemap + "</urlset>\n")
    print("built:", ", ".join(paths))
