#!/bin/sh
# Prépare les deux fichiers à déposer dans WordPress : dist/carnet-equipage.zip et dist/carnet.zip.
set -e
cd "$(dirname "$0")"
sortie="$PWD/dist"
mkdir -p "$sortie"
rm -f "$sortie/carnet-equipage.zip" "$sortie/carnet.zip"
(cd extension && zip -qr "$sortie/carnet-equipage.zip" carnet-equipage)
(cd theme && zip -qr "$sortie/carnet.zip" carnet)
ls -l "$sortie"
