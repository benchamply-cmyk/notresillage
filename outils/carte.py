"""Fabrique les fonds de carte de l'extension à partir de Natural Earth (domaine public).

Entrées, dans le dossier donné : fonds.json (polygones avec « d », la profondeur), terre-50.json, terre-10.json, noms.json.
Sortie : chaque polygone devient [clé, anneau, anneau…], chaque anneau [x0, y0, dx, dy, …] en Mercator, entiers sur 2^20.
"""
import json, math, sys

def point(lon, lat):
    s = math.sin(math.radians(max(-85.05, min(85.05, lat))))
    return round((lon + 180) / 360 * 2**20), round((.5 - math.log((1 + s) / (1 - s)) / (4 * math.pi)) * 2**20)

def anneau(r):
    pts = [point(*c[:2]) for c in r]
    s = [*pts[0]]
    for (a, b), (c, d) in zip(pts, pts[1:]):
        if (a, b) != (c, d): s += [c - a, d - b]
    return s

entree, sortie = sys.argv[1:3]
for nom in ('fonds', 'terre-50', 'terre-10'):
    o = []
    source = json.load(open(f'{entree}/{nom}.json'))
    for f in source.get('features') or [{'geometry': g} for g in source['geometries']]:
        g = f['geometry']
        if not g: continue
        for p in [g['coordinates']] if g['type'] == 'Polygon' else g['coordinates']:
            a = [x for x in map(anneau, p) if len(x) > 6]
            if a: o.append([(f.get('properties') or {}).get('d', 0), *a])
    o.sort(key=lambda p: int(p[0]))
    json.dump(o, open(f'{sortie}/{nom}.json', 'w'), separators=(',', ':'))
json.dump(json.load(open(f'{entree}/noms.json')), open(f'{sortie}/noms.json', 'w'), ensure_ascii=False, separators=(',', ':'))
