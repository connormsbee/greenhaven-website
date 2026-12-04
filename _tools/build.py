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


def review_cards(n, tag=None, maxlen=420):
    rows = [r for r in REV["reviews"] if not tag or tag in r["tags"]]
    if len(rows) < 2:
        rows = REV["reviews"]
    cards = []
    for r in rows[:n]:
        t = html.escape(r["text"])
        if len(t) > maxlen:
            t = t[:maxlen - 20].rsplit(" ", 1)[0] + "…"
        cards.append(f'<article class="rv"><div class="stars" aria-label="5 out of 5 stars">★★★★★</div><p>{t}</p>'
                     f'<div class="rv-by"><span class="av" aria-hidden="true">{html.escape(r["name"][0])}</span><span>{html.escape(r["name"])}<small>Google review</small></span><img class="rv-g" src="/img/google-g.png" alt="Google" width="22" height="22" loading="lazy"></div></article>')
    return "\n".join(cards)


def reviews_block(n, tag=None, title="What Our Customers Say", mode=""):
    if mode == "scroll":
        grid = f"""<div class="rcar" aria-roledescription="carousel" aria-label="Google reviews">
    <button class="rcar-btn prev" type="button" aria-label="Previous reviews">&#8249;</button>
    <div class="rcar-track" tabindex="0">{review_cards(n, tag, 260)}</div>
    <button class="rcar-btn next" type="button" aria-label="More reviews">&#8250;</button>
  </div>
<script>(function(){{var c=document.querySelector(".rcar");if(!c)return;var t=c.querySelector(".rcar-track"),p=c.querySelector(".prev"),n=c.querySelector(".next");function step(){{var f=t.querySelector(".rv");return f?f.getBoundingClientRect().width+16:300}}function upd(){{p.disabled=t.scrollLeft<5;n.disabled=t.scrollLeft+t.clientWidth>=t.scrollWidth-5}}p.addEventListener("click",function(){{t.scrollBy({{left:-step(),behavior:"smooth"}})}});n.addEventListener("click",function(){{t.scrollBy({{left:step(),behavior:"smooth"}})}});t.addEventListener("scroll",upd,{{passive:true}});window.addEventListener("resize",upd);upd();}})();</script>"""
    else:
        grid = f'<div class="rv-grid">{review_cards(n, tag)}</div>'
    return f"""<section class="band sand" id="reviews"><div class="wrap">
  <span class="eyebrow">Reviews</span>
  <h2>{title}</h2>
  <div class="rv-top"><span class="rv-score"><span class="g" aria-hidden="true"><img src="/img/google-g.png" alt="Google" width="20" height="20"></span><span class="stars">★★★★★</span><span class="rv-txt">{REV["rating"]:.1f} from {REV["total"]} Google reviews</span></span></div>
  {grid}
  <div class="rv-more"><a class="btn btn-quote" href="#quote">Get a Free Quote</a><a class="more" href="/reviews/">Read more reviews →</a></div>
</div></section>
"""


BA = json.loads((SRC / "beforeafter.json").read_text())


def ba_block(keys):
    out = []
    for k in keys:
        b = BA[k.strip()]
        place = b.get("place", "").strip()
        cap = html.escape(b["title"] + (f" · {place}" if place else ""))
        fig = lambda side, lab: (f'<figure><img src="/img/{b[side][0]}.webp" alt="{b[side][1]}{(" in " + html.escape(place)) if place else ""}" loading="lazy">'
                                 f'<span class="ba-tag ba-{side}">{lab}</span><span class="ba-cap">{cap}</span></figure>')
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
    return build_raw(page.read_text())


def build_raw(raw):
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
    if fm.get("article"):
        a = fm["article"]
        graph.append({
            "@type": "BlogPosting",
            "headline": fm["h1"],
            "description": fm["description"],
            "image": image,
            "datePublished": a["date"],
            "dateModified": a.get("updated", a["date"]),
            "author": {"@type": "Organization", "name": "Green Haven Outdoor Care", "url": SITE + "/"},
            "publisher": {"@id": SITE + "/#business"},
            "mainEntityOfPage": url,
            "articleSection": a["category"],
            "keywords": a.get("keywords", []),
            "wordCount": a.get("words"),
            "inLanguage": "en-US",
            "isPartOf": {"@type": "Blog", "name": "Green Haven Outdoor Care Blog", "url": SITE + "/blog/"},
            "about": {"@id": SITE + "/#business"},
            "spatialCoverage": {"@type": "Place", "name": "Montgomery County, Pennsylvania"},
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
        mode = parts[3] if len(parts) > 3 else ""
        return reviews_block(n, tag, title, mode)
    body = re.sub(r"\{\{REVIEWS:([^}]*)\}\}", _rv, body)
    body = re.sub(r"\{\{BA:([^}]*)\}\}", lambda m: ba_block(m.group(1).split(",")), body)
    body = re.sub(r"\{\{LATEST_POSTS:(\d+)\}\}", lambda m: post_cards(POSTS[:int(m.group(1))]), body)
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

    article_meta = ""
    if fm.get("article"):
        a = fm["article"]
        article_meta = (f'<meta property="article:published_time" content="{a["date"]}">\n'
                        f'<meta property="article:modified_time" content="{a.get("updated", a["date"])}">\n'
                        f'<meta property="article:section" content="{html.escape(a["category"], quote=True)}">\n'
                        '<link rel="alternate" type="application/rss+xml" title="Green Haven Outdoor Care Blog" href="/blog/feed.xml">\n')
    elif fm["path"] == "/blog/":
        article_meta = '<link rel="alternate" type="application/rss+xml" title="Green Haven Outdoor Care Blog" href="/blog/feed.xml">\n'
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
<meta property="og:type" content="{fm.get('og_type', 'website')}">
<meta property="og:site_name" content="Green Haven Outdoor Care">
<meta property="og:title" content="{t}">
<meta property="og:description" content="{d}">
<meta property="og:image" content="{image}">
<meta property="og:url" content="{url}">
<meta name="twitter:card" content="summary_large_image">
<meta name="robots" content="index, follow, max-image-preview:large">
{article_meta}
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


# ---------- blog ----------
import datetime
import markdown as _md

CAT_SLUG = lambda c: re.sub(r"[^a-z0-9]+", "-", c.lower()).strip("-")


def load_posts():
    posts = []
    for f in sorted((SRC / "posts").glob("*.md")):
        raw = f.read_text()
        m = re.match(r"<!--(.*?)-->\n", raw, re.S)
        fm = json.loads(m.group(1))
        body_md = raw[m.end():]
        fm["html"] = _md.markdown(body_md, extensions=["extra", "sane_lists"])
        words = len(re.findall(r"\w+", body_md))
        fm["minutes"] = max(2, round(words / 220))
        fm["words"] = words
        fm["path"] = f"/blog/{fm['slug']}/"
        if fm.get("draft"):
            continue
        posts.append(fm)
    posts.sort(key=lambda p: p["date"], reverse=True)
    return posts


def nice_date(d):
    dt = datetime.date.fromisoformat(d)
    return dt.strftime("%B ") + str(dt.day) + dt.strftime(", %Y")


def post_cards(posts):
    if not posts:
        return ""
    cards = "".join(
        f'<a class="post-card" href="{p["path"]}"><div class="post-img"><img src="{p["image"]}" alt="{html.escape(p["image_alt"], quote=True)}" loading="lazy"></div>'
        f'<div class="post-body"><span class="post-cat">{html.escape(p["category"])}</span><h3>{html.escape(p["title"])}</h3>'
        f'<p>{html.escape(p["description"])}</p><span class="post-meta">{nice_date(p["date"])} · {p["minutes"]} min read</span></div></a>'
        for p in posts)
    return f'<div class="post-grid">{cards}</div>'


POSTS = load_posts() if (SRC / "posts").exists() else []


def build_post(p, others):
    fm = {
        "path": p["path"],
        "title": p.get("seo_title", p["title"] + " | Green Haven Outdoor Care"),
        "h1": p["title"],
        "description": p["description"],
        "image": p["image"],
        "hero_preload": p["image"],
        "og_type": "article",
        "breadcrumbs": [["Home", "/"], ["Blog", "/blog/"], [p["title"], p["path"]]],
        "article": {"date": p["date"], "updated": p.get("updated", p["date"]), "category": p["category"], "keywords": p.get("keywords", []), "words": p["words"]},
        "faqs": p.get("faqs", []),
        "faq_title": p.get("faq_title", "Common Questions"),
    }
    related = [o for o in others if o["category"] == p["category"]] + [o for o in others if o["category"] != p["category"]]
    rel = ""
    if related:
        rel = f"""<section class="band sand"><div class="wrap">
  <div class="head"><div><span class="eyebrow">Keep reading</span><h2>More From the Blog</h2></div><a class="more" href="/blog/">All articles →</a></div>
  {post_cards(related[:3])}
</div></section>
"""
    body = f"""<article class="band post"><div class="wrap">
  <header class="post-head">
    <span class="post-cat">{html.escape(p["category"])}</span>
    <h1>{html.escape(p["title"])}</h1>
    <p class="lead">{html.escape(p["description"])}</p>
    <p class="post-meta">By the Green Haven Outdoor Care team · {nice_date(p["date"])} · {p["minutes"]} min read</p>
  </header>
  <figure class="post-hero"><img src="{p["image"]}" alt="{html.escape(p["image_alt"], quote=True)}" fetchpriority="high"></figure>
  <div class="prose post-prose">
{p["html"]}
  </div>
  <aside class="post-cta"><div><h2>Want a Pro to Handle It?</h2><p>Green Haven Outdoor Care serves homes and businesses across Collegeville, Trappe and Montgomery County. Free estimates, same-day replies.</p></div><div class="cta-row"><a class="btn btn-quote" href="#quote">Get a Free Quote</a><a class="btn btn-ghost" href="tel:+14845881664">Call (484) 588-1664</a></div></aside>
</div></article>
{{{{FAQ}}}}
{rel}"""
    raw = "<!--" + json.dumps(fm) + "-->\n" + body
    return build_raw(raw)


def build_blog_index():
    cats = []
    for p in POSTS:
        if p["category"] not in cats:
            cats.append(p["category"])
    chips = '<button class="chip on" data-cat="all">All</button>' + "".join(
        f'<button class="chip" data-cat="{CAT_SLUG(c)}">{html.escape(c)}</button>' for c in cats)
    cards = post_cards(POSTS).replace('<a class="post-card"', '<a class="post-card"')
    for p in POSTS:
        cards = cards.replace(f'<a class="post-card" href="{p["path"]}"', f'<a class="post-card" data-cat="{CAT_SLUG(p["category"])}" href="{p["path"]}"', 1)
    fm = {
        "path": "/blog/",
        "title": "Landscaping Tips & How-To Guides | Green Haven Blog",
        "description": "How-to guides, best practices and seasonal landscaping tips for homeowners in Collegeville, Trappe and Montgomery County, PA, from the Green Haven Outdoor Care crew.",
        "image": POSTS[0]["image"] if POSTS else "/img/hero-paver-patio-garden-collegeville-pa.webp",
        "breadcrumbs": [["Home", "/"], ["Blog", "/blog/"]],
    }
    body = f"""<section class="band blog-top"><div class="wrap">
  <span class="eyebrow">The Green Haven blog</span>
  <h1>Landscaping Tips, How-To's &amp; Ideas</h1>
  <p class="lead" style="margin-top:16px">Practical advice from our crew for homeowners in Montgomery County: how to care for your yard and hardscapes, what to plan each season, and ideas for your next project.</p>
  <div class="chips" role="group" aria-label="Filter articles by topic">{chips}</div>
  {cards}
</div></section>
<script>
{{
  const chips=document.querySelectorAll('.chip'),cards=document.querySelectorAll('.post-card[data-cat]');
  chips.forEach(c=>c.addEventListener('click',()=>{{chips.forEach(x=>x.classList.toggle('on',x===c));const k=c.dataset.cat;cards.forEach(a=>a.hidden=!(k==='all'||a.dataset.cat===k))}}));
}}
</script>
"""
    return build_raw("<!--" + json.dumps(fm) + "-->\n" + body)


def build_blog():
    out = []
    for p in POSTS:
        out.append(build_post(p, [o for o in POSTS if o is not p]))
    out.append(build_blog_index())
    return out


if __name__ == "__main__":
    built = [build(p) for p in sorted((SRC / "pages").glob("*.html"))] + build_blog()
    paths = sorted(built)
    lastmod = {p["path"]: p.get("updated", p["date"]) for p in POSTS}
    if POSTS:
        lastmod["/blog/"] = max(lastmod.values())
    sitemap = "".join(
        f"  <url><loc>{SITE}{p}</loc>" + (f"<lastmod>{lastmod[p]}</lastmod>" if p in lastmod else "") + "</url>\n"
        for p in paths)
    rss_items = "".join(
        f"<item><title>{html.escape(p['title'])}</title><link>{SITE}{p['path']}</link><guid>{SITE}{p['path']}</guid>"
        f"<pubDate>{datetime.date.fromisoformat(p['date']).strftime('%a, %d %b %Y')} 12:00:00 -0500</pubDate>"
        f"<category>{html.escape(p['category'])}</category><description>{html.escape(p['description'])}</description></item>\n"
        for p in POSTS)
    (ROOT / "blog").mkdir(exist_ok=True)
    (ROOT / "blog" / "feed.xml").write_text(
        '<?xml version="1.0" encoding="UTF-8"?>\n<rss version="2.0"><channel>'
        f"<title>Green Haven Outdoor Care Blog</title><link>{SITE}/blog/</link>"
        "<description>Landscaping tips, how-to guides and seasonal advice for Montgomery County, PA homeowners.</description>"
        "<language>en-us</language>\n" + rss_items + "</channel></rss>\n")
    llms = (ROOT / "llms.txt").read_text()
    block = "<!-- blog:start -->\n" + "".join(
        f"- [{p['title']}]({SITE}{p['path']}): {p['description']}\n" for p in POSTS) + "<!-- blog:end -->"
    if "<!-- blog:start -->" in llms:
        llms = re.sub(r"<!-- blog:start -->.*?<!-- blog:end -->", lambda m: block, llms, flags=re.S)
    else:
        llms = llms.replace("- [Landscaping tips, how-to guides and seasonal advice](https://greenhavenoutdoor.com/blog/)\n",
                            "- [Landscaping tips, how-to guides and seasonal advice](https://greenhavenoutdoor.com/blog/)\n" + block + "\n", 1)
    (ROOT / "llms.txt").write_text(llms)
    (ROOT / "sitemap.xml").write_text(
        '<?xml version="1.0" encoding="UTF-8"?>\n'
        '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' + sitemap + "</urlset>\n")
    print("built:", ", ".join(paths))
