#!/bin/sh
# Prépare les deux fichiers à déposer dans WordPress : dist/carnet-equipage.zip et dist/carnet.zip.
# PRIVE=dossier : images gardées hors du dépôt (photo d'accueil, icônes), rangées comme ici et posées par-dessus.
set -e
cd "$(dirname "$0")"
sortie="$PWD/dist"
tas="$(mktemp -d)"
trap 'rm -rf "$tas"' EXIT
mkdir -p "$sortie"
rm -f "$sortie/carnet-equipage.zip" "$sortie/carnet.zip"
cp -r extension theme "$tas/"
[ -z "$PRIVE" ] || cp -r "$PRIVE/extension" "$PRIVE/theme" "$tas/"
(cd "$tas/extension" && zip -qr "$sortie/carnet-equipage.zip" carnet-equipage)
(cd "$tas/theme" && zip -qr "$sortie/carnet.zip" carnet)
ls -l "$sortie"
