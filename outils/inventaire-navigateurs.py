#!/usr/bin/env python3
"""Inventaire des fonctions de navigateur employées par le site : JavaScript propre (js/*.js), bibliothèques (js/lib),
CSS (css/*.css), HTML (*.html) et scripts inline des pages. Une ligne par motif, avec le nombre d'occurrences par fichier.

    python3 outils/inventaire-navigateurs.py            depuis la racine du dépôt
    python3 outils/inventaire-navigateurs.py /chemin    un autre dossier (une copie, un paquet)

C'est la matière première de docs/site/MATRICE-COMPATIBILITE-NAVIGATEURS-*.md : les seuils de version et les replis s'y ajoutent
à la main (tables MDN / caniuse, lecture des gardes dans le code). Un motif trouvé n'est pas forcément un problème : la matrice
dit, pour chacun, ce que le code fait quand la fonction manque. Lecture seule, aucune dépendance."""
import re
import sys
import pathlib

R = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else '.')
JS = sorted(R.glob('js/*.js'))
LIB = sorted(R.glob('js/lib/*.js'))
CSS = sorted(R.glob('css/*.css'))
HTML = sorted(R.glob('*.html'))


def lire(p):
    return p.read_text(encoding='utf-8', errors='replace')


MOTIFS_JS = [
    ('?. (chaînage optionnel, ES2020)', r'\?\.(?![0-9])'),
    ('?? (ES2020)', r'\?\?(?!=)'),
    ('??= ||= &&= (ES2021)', r'(\?\?=|\|\|=|&&=)'),
    ('async/await (ES2017)', r'\b(async|await)\b'),
    ('regex lookbehind (?<=', r'\(\?<[=!]'),
    ('regex groupes nommés (?<nom>', r'\(\?<[A-Za-z]'),
    ('matchAll / flat / Object.fromEntries / Promise.allSettled', r'\.matchAll\(|\.(flat|flatMap)\(|Object\.fromEntries|Promise\.(allSettled|any)\b'),
    ('globalThis', r'\bglobalThis\b'),
    ('BigInt', r'\bBigInt\b|\b\d+n\b'),
    ('API 2021+ : Array.at / Object.hasOwn / structuredClone / replaceAll / findLast / toSorted (vérifier : .at( peut être une méthode maison)', r'\.at\(|Object\.hasOwn|structuredClone|\.replaceAll\(|\.findLast\(|\.toSorted\('),
    ('ResizeObserver', r'ResizeObserver'),
    ('ResizeObserver protégé par un test', r"(typeof\s+ResizeObserver|window\.ResizeObserver|'ResizeObserver' in)"),
    ('IntersectionObserver', r'IntersectionObserver'),
    ('fetch(', r'\bfetch\('),
    ('AbortController', r'AbortController'),
    ('matchMedia(', r'matchMedia\('),
    ("addEventListener('change') (MediaQueryList ou champ de formulaire : lire le contexte)", r"\.addEventListener\(\s*'change'"),
    ('MediaQueryList.addListener (ancien)', r'\.addListener\('),
    ('AudioContext (sans préfixe)', r'\bAudioContext\b'),
    ('webkitAudioContext (repli)', r'webkitAudioContext'),
    ('createMediaElementSource / createAnalyser', r'createMediaElementSource|createAnalyser'),
    ('requestIdleCallback', r'requestIdleCallback'),
    ('navigator.connection', r'navigator\.connection'),
    ('navigator.userActivation', r'userActivation'),
    ('Pointer events', r'\bpointer(down|up|move|cancel)\b|PointerEvent'),
    ('scrollIntoView({…})', r'scrollIntoView\(\s*\{'),
    ('scrollTo({…}) / scroll({…})', r'\.(scrollTo|scroll)\(\s*\{'),
    ('URLSearchParams', r'URLSearchParams'),
    ('Intl.DateTimeFormat', r'Intl\.DateTimeFormat'),
    ('formatToParts', r'formatToParts'),
    ('formatRange(ToParts)', r'formatRange'),
    ('dateStyle/timeStyle', r'\b(dateStyle|timeStyle)\b'),
    ('Intl.RelativeTimeFormat/ListFormat/PluralRules', r'Intl\.(RelativeTimeFormat|ListFormat|PluralRules)'),
    ('replaceChildren', r'replaceChildren'),
    ('append(/prepend(/after(/before(', r'\.(append|prepend|after|before)\('),
    ('closest(', r'\.closest\('),
    ('Element.animate (Web Animations)', r'\.animate\('),
    ('document.fonts', r'document\.fonts'),
    ('<dialog> showModal / inert / popover', r'showModal|\.inert\b|popover'),
    ("getContext('webgl2')", r"getContext\(\s*['\"]webgl2['\"]"),
    ("getContext('webgl')", r"getContext\(\s*['\"](webgl|experimental-webgl)['\"]"),
    ('failIfMajorPerformanceCaveat', r'failIfMajorPerformanceCaveat'),
    ('preserveDrawingBuffer', r'preserveDrawingBuffer'),
    ('getExtension(', r'getExtension\(\s*[\'"][A-Za-z_]+'),
    ('#version 300 es (GLSL ES 3.0 : WebGL2)', r'#version 300 es'),
    ('highp', r'\bhighp\b'),
    ('transform feedback / texStorage2D / drawArraysInstanced', r'TransformFeedback|texStorage2D|drawArraysInstanced|vertexAttribDivisor'),
    ('textures flottantes : RGBA16F / RGBA32F / HALF_FLOAT / gl.FLOAT', r'RGBA16F|RGBA32F|HALF_FLOAT|gl\.FLOAT\b'),
    ('OffscreenCanvas / createImageBitmap', r'OffscreenCanvas|createImageBitmap'),
    ('localStorage', r'localStorage'),
    ('history.replaceState/pushState', r'history\.(replaceState|pushState)'),
    ('serviceWorker', r'serviceWorker'),
    ('passive: true', r'passive\s*:\s*true'),
    ('ES2015 : const/let/=>/`', r'\b(const|let)\b|=>|`'),
    ('classes ES2015', r'\bclass\s+[A-Z]\w*\s*[{e]'),
    ('import/export (modules)', r'^\s*(import|export)\s'),
]
MOTIFS_CSS = [
    ('variables CSS (--x)', r'--[a-z]'),
    ('clamp(', r'\bclamp\('),
    ('min()/max()', r'(?<![a-z-])(min|max)\('),
    ('display: grid', r'display\s*:\s*(inline-)?grid'),
    ('gap: (flex ou grid)', r'(?<![a-z-])gap\s*:'),
    ('row-gap/column-gap', r'(row|column)-gap\s*:'),
    ('inset: (raccourci)', r'^\s*inset\s*:'),
    ('aspect-ratio', r'aspect-ratio\s*:'),
    (':focus-visible', r':focus-visible'),
    (':hover et :focus-visible dans la même liste de sélecteurs (règle entière ignorée sans :focus-visible)', r'^[^{\n]*:hover[^{\n]*:focus-visible[^{\n]*\{|^[^{\n]*:focus-visible[^{\n]*:hover[^{\n]*\{'),
    (':is( / :where(', r':(is|where)\('),
    (':has(', r':has\('),
    ('::marker / ::backdrop', r'::(marker|backdrop)'),
    (':focus-within', r':focus-within'),
    ('svh/lvh/dvh', r'\d(svh|lvh|dvh|svw|dvw)\b'),
    ('scroll-behavior', r'scroll-behavior\s*:'),
    ('overscroll-behavior', r'overscroll-behavior'),
    ('scroll-snap-type', r'scroll-snap-type'),
    ('scroll-margin/padding', r'scroll-(margin|padding)'),
    ('position: sticky', r'position\s*:\s*sticky'),
    ('backdrop-filter (sans préfixe)', r'(?<!-)backdrop-filter\s*:'),
    ('-webkit-backdrop-filter', r'-webkit-backdrop-filter'),
    ('mix-blend-mode', r'mix-blend-mode'),
    ('object-fit', r'object-fit'),
    ('filter:', r'(?<![a-z-])filter\s*:'),
    ('clip-path', r'(?<!-)clip-path\s*:'),
    ('mask (sans préfixe)', r'(?<!-)mask(-image|-size|-position|-repeat)?\s*:'),
    ('translate:/scale:/rotate: (propriétés individuelles)', r'(?<![a-z-])(translate|scale|rotate)\s*:'),
    ('propriétés logiques (inline/block)', r'(margin|padding|inset|border)-(inline|block)(-start|-end)?\s*:|(inline|block)-size\s*:'),
    ('color-mix( / oklch( / lab(', r'color-mix\(|\b(oklch|oklab|lab|lch)\('),
    ('rgb( espace / alpha)', r'rgba?\(\s*\d+\s+\d+\s+\d+'),
    ('#rrggbbaa', r'#[0-9a-fA-F]{8}\b'),
    ('text-wrap', r'text-wrap\s*:'),
    ('text-underline-offset / text-decoration-thickness', r'text-(underline-offset|decoration-thickness)'),
    ('font-variation-settings', r'font-variation-settings'),
    ('font-display', r'font-display'),
    ('@supports', r'@supports'),
    ('@supports selector(', r'@supports\s+(not\s+)?selector\('),
    ('@supports not (', r'@supports\s+not\s*\('),
    ('@media prefers-reduced-motion', r'prefers-reduced-motion'),
    ('@media prefers-color-scheme', r'prefers-color-scheme'),
    ('@media hover/pointer', r'\((hover|pointer|any-hover|any-pointer)\s*:'),
    ('@container / @layer / @property / imbrication (&)', r'@container|@layer|@property|^\s*&'),
    ('content-visibility / contain:', r'content-visibility|(?<![a-z-])contain\s*:'),
    ('will-change', r'will-change'),
    ('overflow: clip', r'overflow(-x|-y)?\s*:\s*clip'),
    ('fit-content/min-content/max-content', r'\b(fit|min|max)-content\b'),
    ('touch-action', r'touch-action'),
    ('env(safe-area', r'env\(safe-area'),
    ('accent-color / color-scheme', r'(accent-color|color-scheme)\s*:'),
    ('appearance: (sans préfixe)', r'(?<!-)appearance\s*:'),
    ('-webkit-appearance', r'-webkit-appearance'),
    ('transition-behavior / @starting-style / linear()', r'transition-behavior|@starting-style|\blinear\(\s*[0-9]'),
    ('scrollbar-width/color', r'scrollbar-(width|color)'),
    ('::-webkit-scrollbar', r'::-webkit-scrollbar'),
    ('@font-face', r'@font-face'),
    ("format('woff2')", r"format\(\s*['\"]woff2['\"]\)"),
    ("format('woff') (repli)", r"format\(\s*['\"]woff['\"]\)"),
    ('unicode-range', r'unicode-range'),
    ('vh / vw', r'\d(vh|vw|vmin|vmax)\b'),
    ('place-items/place-content', r'place-(items|content)'),
]
MOTIFS_HTML = [
    ('<script type="module"> / nomodule / importmap', r'type\s*=\s*"module"|nomodule|importmap'),
    ('<dialog / inert / popover', r'<dialog|\binert\b|popover'),
    ('loading="lazy"', r'loading\s*=\s*"lazy"'),
    ('decoding="async"', r'decoding\s*=\s*"async"'),
    ('fetchpriority', r'fetchpriority'),
    ('<picture> / srcset', r'<picture|srcset='),
    ('image/webp / image/avif', r'image/(webp|avif)'),
    ('<video', r'<video'),
    ('playsinline', r'playsinline'),
    ('autoplay', r'\bautoplay\b'),
    ('<audio', r'<audio'),
    ('preload=', r'preload\s*='),
    ('rel="preload" / modulepreload', r'rel\s*=\s*"(module)?preload"'),
    ('<meta theme-color / color-scheme / manifest', r'theme-color|name\s*=\s*"color-scheme"|rel\s*=\s*"manifest"'),
    ('<details> / <template>', r'<details|<template'),
    ('<svg inline', r'<svg'),
    ('<canvas', r'<canvas'),
    ('<noscript>', r'<noscript'),
    ('.m4a / .mp4 / .webm', r'\.(m4a|mp4|webm)\b'),
    ('polices externes (fonts.googleapis / gstatic)', r'fonts\.(googleapis|gstatic)\.com'),
    ('CDN (jsdelivr/unpkg/cdnjs)', r'(jsdelivr|unpkg|cdnjs)'),
]


def table(titre, motifs, fichiers, flags=re.M):
    print(f'\n### {titre}\n')
    textes = {p: lire(p) for p in fichiers}
    for lib, rx in motifs:
        r = re.compile(rx, flags)
        comptes = {p.relative_to(R).as_posix(): len(r.findall(t)) for p, t in textes.items()}
        comptes = {k: v for k, v in comptes.items() if v}
        print((f'- **{lib}** : ' + ', '.join(f'{k} ({v})' for k, v in comptes.items())) if comptes else f'- {lib} : —')


table('JavaScript du site (js/*.js, hors lib)', MOTIFS_JS, JS)
table('Bibliothèques (js/lib)', [m for m in MOTIFS_JS if 'ES2015' not in m[0]], LIB)
table('CSS (css/*.css)', MOTIFS_CSS, CSS)
table('HTML (*.html)', MOTIFS_HTML, HTML, re.M | re.I)
print('\n### JavaScript inline des pages HTML\n')
for p in HTML:
    blocs = re.findall(r'<script(?![^>]*\bsrc=)[^>]*>(.*?)</script>', lire(p), re.S | re.I)
    code = '\n'.join(blocs)
    if code.strip():
        trouve = [lib for lib, rx in MOTIFS_JS if re.search(rx, code, re.M)]
        print(f'- {p.name} ({len(blocs)} bloc(s), {len(code)} car.) : ' + ('; '.join(trouve) if trouve else 'rien de notable'))
