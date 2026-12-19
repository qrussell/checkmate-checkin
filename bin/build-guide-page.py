#!/usr/bin/env python3
"""Build docs/guide/index.html, the website's help guide page, from docs/guide/*.md.

Also refreshes the list of help topics on docs/index.html.
Run after changing the guide:  pip install markdown && python3 bin/build-guide-page.py
The Markdown files stay the source; the page is generated and committed.
"""
import html, pathlib, re
import markdown

ROOT = pathlib.Path(__file__).resolve().parent.parent
G = ROOT / 'docs' / 'guide'
REPO = 'https://github.com/qrussell/checkmate-checkin/blob/main/docs/'
PARTS = [('overview', 'README.md', 'Overview'), ('programs', 'scenarios.md', 'Setups by program'), ('admins', 'admins.md', 'Setting up'),
         ('payments', 'payments.md', 'Payments'),
         ('staff', 'staff.md', 'Running check-in'), ('stations', 'stations.md', 'Stations and kiosks'),
         ('families', 'families.md', 'Families and members')]
FMAP = {f: k for k, f, _ in PARTS}
KEYS = '|'.join(FMAP.values())


def part(key, fname):
    md = (G / fname).read_text(encoding='utf-8')
    md = re.sub(r'\n---\n\n(Next:|\[Back).*\Z', '\n', md, flags=re.S)  # the page has its own next links
    # The page has its own h1: each part's title becomes an h2, and so on down.
    md = re.sub(r'(?m)^(#{1,5}) ', r'#\1 ', md)
    h = markdown.markdown(md, extensions=['tables', 'fenced_code', 'toc'])

    def link(m):
        href = m.group(1)
        if href.startswith(('http', '#')):
            return m.group(0)
        page, _, anchor = href.partition('#')
        if page in FMAP:
            return 'href="#%s"' % (FMAP[page] + ('--' + anchor if anchor else ''))
        if page.startswith('../'):
            return 'href="%s%s" target="_top"' % (REPO, page[3:] + ('#' + anchor if anchor else ''))
        return m.group(0)

    h = re.sub(r'href="([^"]+)"', link, h)
    h = re.sub(r'href="#(?!(?:%s)\b)([a-z0-9-]+)"' % KEYS, lambda m: 'href="#%s--%s"' % (key, m.group(1)), h)
    h = re.sub(r'href="(https?://[^"]+)"(?! target)', r'href="\1" target="_top"', h)
    h = re.sub(r'id="([a-z0-9-]+)"', lambda m: 'id="%s--%s"' % (key, m.group(1)), h)
    h = re.sub(r'<img (?![^>]*loading)', '<img loading="lazy" ', h)
    h = re.sub(r'<p>(<img [^>]*>)</p>', r'<figure class="ck-fig">\1</figure>', h)
    h = re.sub(r'<table>', '<div class="ck-scroll"><table>', h).replace('</table>', '</table></div>')
    return h


nav = '\n    '.join('<a href="#%s">%s</a>' % (k, html.escape(l)) for k, _, l in PARTS)
body = '\n'.join('<section id="%s" class="ck-part">%s</section>' % (k, part(k, f)) for k, f, _ in PARTS)
tpl = (ROOT / 'bin' / 'guide-page-template.html').read_text(encoding='utf-8')
(G / 'index.html').write_text(tpl.replace('{{NAV}}', nav).replace('{{BODY}}', body), encoding='utf-8')
print('wrote docs/guide/index.html')

# The home page's searchable list of help topics, between its two markers.
out = []
for k, f, label in PARTS:
    page = part(k, f)
    for lvl, hid, title in re.findall(r'<h([34]) id="([^"]+)">(.*?)</h\1>', page):
        title = re.sub(r'<[^>]+>', '', title)
        title = re.sub(r'^\d+\.\s*', '', html.unescape(title))
        out.append('<li><a href="guide/#%s" target="_top"><span>%s</span><small>%s</small></a></li>' % (hid, html.escape(title), html.escape(label)))
home = ROOT / 'docs' / 'index.html'
s = home.read_text(encoding='utf-8')
s = re.sub(r'(<!-- guide-topics -->).*?(<!-- /guide-topics -->)', lambda m: m.group(1) + '\n' + '\n'.join(out) + '\n' + m.group(2), s, flags=re.S)
home.write_text(s, encoding='utf-8')
print('updated the help topics in docs/index.html (%d)' % len(out))
