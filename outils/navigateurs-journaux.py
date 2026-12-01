#!/usr/bin/env python3
"""navigateurs-journaux.py : la part de chaque navigateur dans les journaux du serveur, sans traceur.

    python3 outils/navigateurs-journaux.py access.log [autre.log.gz ...] [--csv sortie.csv] [--depuis AAAA-MM-JJ]

Lit des journaux Apache ou nginx au format « combined » (clairs ou .gz), ne garde que les pages HTML
servies (code 200, adresse « / » ou « .html », robots écartés), compte UNE visite par agent utilisateur
et par jour (l'adresse IP n'est utilisée que pour ce dédoublonnage, en mémoire, jamais écrite), puis
répartit par navigateur et par version, et estime le palier du site pour chacun :
  A  plein     Chrome / Edge ≥ 80, Firefox ≥ 74, Safari ≥ 15, iOS ≥ 15 (WebGL2 probable, ?. et ?? lus)
  B  allégé    Chrome 56–79, Firefox 51–73, Safari 13.1–14, iOS 13.4–14 : pas de nuée (WebGL2 absent
               ou syntaxe 2020 non lue), défilement natif
  C  statique  en dessous : seule la page sans script
La carte graphique n'est pas dans les journaux : un Chrome récent sur un poste sans accélération est
compté « A » ici et sera « B » en réalité (voir diagnostic.html).
"""
import collections, gzip, hashlib, re, sys

UA_BOT = re.compile(r'bot|crawl|spider|slurp|facebookexternalhit|preview|curl|wget|python|go-http|java/|headless|lighthouse|pingdom|uptime|monitor', re.I)
LIGNE = re.compile(r'^(?P<ip>\S+) \S+ \S+ \[(?P<date>[^\]]+)\] "(?P<methode>\S+) (?P<adresse>\S+) [^"]*" (?P<code>\d{3}) \S+ "[^"]*" "(?P<ua>[^"]*)"')
MOIS = {m: i for i, m in enumerate(['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'], 1)}


def navigateur(ua):
    """(famille, version majeure, système) d'après l'agent utilisateur."""
    m = re.search(r'iPhone OS (\d+)_|CPU OS (\d+)_', ua)
    if m and 'Safari' in ua and 'CriOS' not in ua and 'FxiOS' not in ua:
        return 'Safari iOS', int(m.group(1) or m.group(2)), 'iOS'
    if (m := re.search(r'Edg/(\d+)', ua)): return 'Edge', int(m.group(1)), systeme(ua)
    if (m := re.search(r'OPR/(\d+)', ua)): return 'Opera', int(m.group(1)), systeme(ua)
    if (m := re.search(r'SamsungBrowser/(\d+)', ua)): return 'Samsung Internet', int(m.group(1)), systeme(ua)
    if (m := re.search(r'Firefox/(\d+)', ua)): return 'Firefox', int(m.group(1)), systeme(ua)
    if (m := re.search(r'(?:Chrome|CriOS)/(\d+)', ua)): return 'Chrome', int(m.group(1)), systeme(ua)
    if 'Safari/' in ua and (m := re.search(r'Version/(\d+)', ua)): return 'Safari', int(m.group(1)), systeme(ua)
    return 'Autre', 0, systeme(ua)


def systeme(ua):
    if 'Windows' in ua: return 'Windows'
    if 'Android' in ua: return 'Android'
    if 'Mac OS X' in ua: return 'macOS'
    if 'CrOS' in ua: return 'ChromeOS'
    if 'Linux' in ua: return 'Linux'
    return 'autre'


def palier(famille, version):
    if famille in ('Chrome', 'Edge', 'Opera', 'Samsung Internet'):
        v = version if famille != 'Opera' else version + 14            # Opera 66 ≈ Chrome 80
        if famille == 'Samsung Internet': v = {9: 67, 10: 71, 11: 75, 12: 79, 13: 83, 14: 87}.get(version, 90 if version >= 15 else 60)
        return 'A' if v >= 80 else ('B' if v >= 56 else 'C')
    if famille == 'Firefox': return 'A' if version >= 74 else ('B' if version >= 51 else 'C')
    if famille == 'Safari': return 'A' if version >= 15 else ('B' if version >= 13 else 'C')
    if famille == 'Safari iOS': return 'A' if version >= 15 else ('B' if version >= 13 else 'C')
    return '?'


def lire(chemin):
    ouvrir = gzip.open if chemin.endswith('.gz') else open
    with ouvrir(chemin, 'rt', encoding='utf-8', errors='replace') as f:
        for ligne in f:
            yield ligne


def main(argv):
    fichiers, csv, depuis = [], None, None
    i = 0
    while i < len(argv):
        if argv[i] == '--csv': csv = argv[i + 1]; i += 2
        elif argv[i] == '--depuis': depuis = argv[i + 1]; i += 2
        else: fichiers.append(argv[i]); i += 1
    if not fichiers:
        print(__doc__); return 2
    visites = set()
    compte = collections.Counter()
    systemes = collections.Counter()
    jours = set()
    for chemin in fichiers:
        for ligne in lire(chemin):
            m = LIGNE.match(ligne)
            if not m or m.group('code') != '200' or m.group('methode') != 'GET': continue
            adresse = m.group('adresse').split('?')[0]
            if not (adresse.endswith('/') or adresse.endswith('.html')): continue
            ua = m.group('ua')
            if not ua or ua == '-' or UA_BOT.search(ua): continue
            d = m.group('date')                       # 30/Nov/2026:14:02:15 +0100
            try:
                jour = '%s-%02d-%s' % (d[7:11], MOIS[d[3:6]], d[0:2])
            except KeyError:
                continue
            if depuis and jour < depuis: continue
            jours.add(jour)
            cle = hashlib.sha1((m.group('ip') + '|' + ua + '|' + jour).encode()).hexdigest()
            if cle in visites: continue
            visites.add(cle)
            fam, ver, sys_ = navigateur(ua)
            compte[(fam, ver)] += 1
            systemes[sys_] += 1
    total = sum(compte.values())
    if not total:
        print('Aucune visite de page HTML trouvée.'); return 1
    print('Visites (un agent par jour) : %d, sur %d jour(s)\n' % (total, len(jours)))
    print('%-18s %-8s %-7s %8s %7s' % ('Navigateur', 'version', 'palier', 'visites', 'part'))
    paliers = collections.Counter()
    lignes_csv = ['navigateur;version;palier;visites;part']
    for (fam, ver), n in sorted(compte.items(), key=lambda x: (-x[1], x[0])):
        p = palier(fam, ver)
        paliers[p] += n
        print('%-18s %-8s %-7s %8d %6.1f%%' % (fam, ver or '?', p, n, 100 * n / total))
        lignes_csv.append('%s;%s;%s;%d;%.1f' % (fam, ver or '?', p, n, 100 * n / total))
    print('\nPar palier :')
    for p in ['A', 'B', 'C', '?']:
        if paliers[p]: print('  %s  %6d  %5.1f%%  %s' % (p, paliers[p], 100 * paliers[p] / total, {'A': 'plein', 'B': 'allégé', 'C': 'statique', '?': 'inconnu'}[p]))
    print('\nPar système :')
    for s, n in systemes.most_common(): print('  %-10s %6d  %5.1f%%' % (s, n, 100 * n / total))
    if csv:
        with open(csv, 'w', encoding='utf-8') as f: f.write('\n'.join(lignes_csv) + '\n')
        print('\nCSV écrit :', csv)
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv[1:]))
