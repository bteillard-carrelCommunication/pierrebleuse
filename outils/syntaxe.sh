#!/bin/sh
# Vérifie les scripts du site : la syntaxe (JavaScriptCore, fourni par macOS) et le NIVEAU DE LANGAGE.
#   sh outils/syntaxe.sh            tous les fichiers de js/ (hors js/lib/) et de data/
#   sh outils/syntaxe.sh js/main.js un fichier
#
# Niveau de langage (30/11/2026) : le site promet de rester lisible jusqu'à Safari 13.1, Chrome 80 et
# Firefox 74 (ES2020 : « ?. » et « ?? » compris). Au-delà, une seule construction récente dans un
# fichier le fait échouer en entier sur ces navigateurs, sans message. Sont donc REFUSÉES (code 1) :
# champs de classe et membres privés (ES2022), « ??= », « ||= », « &&= » et les séparateurs
# numériques (ES2021), les regex avec lookbehind « (?<= » (Safari 16.4). Sont SIGNALÉES, à protéger
# d'un test de présence : les API qui manquent aux mêmes navigateurs (structuredClone, Object.hasOwn,
# replaceAll, requestIdleCallback, randomUUID, toSorted, findLast, Object.groupBy, Promise.withResolvers,
# AbortSignal.timeout, Array.fromAsync). La page diagnostic.html est en ES5 : elle n'est pas concernée.
JSC=/System/Library/Frameworks/JavaScriptCore.framework/Versions/Current/Helpers/jsc
cd "$(dirname "$0")/.." || exit 1
[ $# -gt 0 ] || set -- js/*.js data/*.js
code=0
for f in "$@"; do
  r=$("$JSC" -e "try { new Function(readFile('$f')); print('ok') } catch (e) { print('ERREUR ' + e + ' (ligne ' + e.line + ')') }" 2>&1)
  [ "$r" = "ok" ] || { echo "$f : $r"; code=1; }
done
[ $code -eq 0 ] && echo "syntaxe : $# fichier(s) sans erreur"

# Niveau de langage. Les commentaires et les chaînes ne sont pas distingués : un faux positif se lit à
# l'œil et se contourne en reformulant.
signaler() {   # signaler <fichier> <motif> <message> : écrit les lignes trouvées, rend 0 s'il y en a
  grep -nE "$2" "$1" | grep -vE '^[0-9]+:\s*(//|\*|/\*)' | sed "s|^|$1 : $3 : |"
  [ "$(grep -cE "$2" "$1")" != "0" ] && [ -n "$(grep -nE "$2" "$1" | grep -vE '^[0-9]+:\s*(//|\*|/\*)')" ]
}
refus=0
for f in "$@"; do
  case "$f" in js/lib/*|data/*) continue ;; esac
  signaler "$f" '(\?\?=|\|\|=|&&=)' 'affectation logique (ES2021)' && refus=1
  signaler "$f" '^\s+(static\s+)?#[A-Za-z_$]' 'membre privé de classe (ES2022)' && refus=1
  signaler "$f" '\(\?<[=!]' 'regex lookbehind (Safari 16.4)' && refus=1
  signaler "$f" '\b[0-9]+_[0-9]+\b' 'séparateur numérique (ES2021)' && refus=1
  signaler "$f" '\b(structuredClone|requestIdleCallback|Object\.hasOwn|Object\.groupBy|Map\.groupBy|Promise\.withResolvers|Array\.fromAsync|AbortSignal\.timeout|crypto\.randomUUID)\b|\.(replaceAll|toSorted|toReversed|findLast|findLastIndex)\(' 'API absente des navigateurs de 2020, à protéger d'"'"'un test' >/dev/null && \
    grep -nE '\b(structuredClone|requestIdleCallback|Object\.hasOwn|Object\.groupBy|Map\.groupBy|Promise\.withResolvers|Array\.fromAsync|AbortSignal\.timeout|crypto\.randomUUID)\b|\.(replaceAll|toSorted|toReversed|findLast|findLastIndex)\(' "$f" | sed "s|^|$f : API absente des navigateurs de 2020, à protéger d'un test : |"
done
if [ $refus -eq 1 ]; then echo "niveau de langage : des constructions au-delà d'ES2020 sont refusées (voir ci-dessus)"; exit 1; fi
echo "niveau de langage : ES2020 au plus, rien à signaler"
exit $code
