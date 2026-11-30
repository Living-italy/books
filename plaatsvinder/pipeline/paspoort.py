"""Gemeentepaspoort, stap 1: rijtijden naar voorzieningen vanaf elk bewoond punt in de gemeente, en een lijst
met naam en adres van de voorzieningen in en rond de gemeente.

Gebruik:  python pipeline/paspoort.py 018036          (Castana)

Werkwijze
- Bewoonde punten: alle gebouwen uit OpenStreetMap binnen de gemeentegrens (ISTAT), zonder schuren, stallen,
  garages en bedrijfshallen. Ze worden samengevoegd in vakjes van 100 x 100 m; per vakje één punt (het midden
  van de gebouwen), dat meetelt naar het aantal gebouwen.
- Voorzieningen: officiële lijsten waar die er zijn (apotheken: ministerie van Volksgezondheid; ziekenhuizen met
  spoedeisende hulp: dezelfde lijst als de verkenner), anders OpenStreetMap.
- Rijtijd: OSRM (auto, zonder file) van elk bewoond punt naar de dichtstbijzijnde voorziening van elke soort.
  Per soort: kortste, gewone (mediaan, gewogen naar gebouwen) en langste rijtijd.
- Adres: uit OpenStreetMap of de officiële lijst; anders de dichtstbijzijnde straat met naam ("nabij ...").
"""
import json
import subprocess
import sys
import time
from pathlib import Path

import geopandas as gpd
import numpy as np
import pandas as pd
from shapely.geometry import Point, shape
from shapely.strtree import STRtree

sys.path.insert(0, str(Path(__file__).parent))
from config import OSM_PBF, RAW, ROOT, WORK  # noqa: E402
import routing  # noqa: E402

UIT = ROOT / "data" / "paspoort"
PW = WORK / "paspoort"
COM = RAW / "x" / "limiti" / "Com01012026_g" / "Com01012026_g_WGS84.shp"
MARGE = 0.45   # graden rond de gemeente waarin voorzieningen worden gezocht (ongeveer 40 tot 50 km)

GEEN_WONING = {"barn", "shed", "garage", "garages", "roof", "greenhouse", "farm_auxiliary", "industrial", "warehouse",
               "hangar", "stable", "cowshed", "sty", "transformer_tower", "service", "ruins", "construction", "bunker",
               "carport", "silo", "storage_tank", "tank", "water_tower", "chapel", "church", "cabin", "hut", "toilets",
               "kiosk", "commercial", "retail", "manufacture", "power", "parking", "bridge", "tower", "container"}

# soort: (label, groep, toets op OSM-tags); apotheek en spoedeisende hulp komen uit officiële lijsten
SOORTEN = {
    "spoedeisende_hulp": ("Spoedeisende hulp (pronto soccorso)", "zorg", None),
    "apotheek": ("Apotheek", "zorg", None),
    "huisarts": ("Huisarts of medisch centrum", "zorg", lambda t: t.get("amenity") in ("doctors", "clinic") or t.get("healthcare") in ("doctor", "centre")),
    "tandarts": ("Tandarts", "zorg", lambda t: t.get("amenity") == "dentist" or t.get("healthcare") == "dentist"),
    "supermarkt": ("Supermarkt", "winkels", lambda t: t.get("shop") == "supermarket"),
    "winkel": ("Levensmiddelenwinkel, bakker of slager", "winkels", lambda t: t.get("shop") in ("convenience", "greengrocer", "bakery", "butcher", "general", "deli", "dairy", "pasta", "farm")),
    "bar": ("Bar of café", "dagelijks leven", lambda t: t.get("amenity") in ("bar", "cafe", "pub")),
    "restaurant": ("Restaurant of pizzeria", "dagelijks leven", lambda t: t.get("amenity") in ("restaurant", "fast_food")),
    "geldautomaat": ("Bank of geldautomaat", "dagelijks leven", lambda t: t.get("amenity") in ("bank", "atm") or t.get("atm") == "yes"),
    "post": ("Postkantoor", "dagelijks leven", lambda t: t.get("amenity") == "post_office"),
    "tankstation": ("Tankstation", "dagelijks leven", lambda t: t.get("amenity") == "fuel"),
    "kinderopvang": ("Kinderopvang (asilo nido, 0 tot 3 jaar)", "scholen", lambda t: t.get("amenity") == "childcare"),
    "kleuterschool": ("Kleuterschool (scuola dell'infanzia, 3 tot 6 jaar)", "scholen", None),
    "basisschool": ("Basisschool (scuola primaria, 6 tot 11 jaar)", "scholen", None),
    "middelbare_school": ("Middenschool (scuola secondaria di primo grado, 11 tot 14 jaar)", "scholen", None),
    "bovenbouw": ("Bovenbouw (liceo, technisch of beroepsonderwijs, 14 tot 19 jaar)", "scholen", None),
    "station": ("Treinstation", "vervoer", lambda t: t.get("railway") in ("station", "halt") and t.get("station") not in ("subway", "light_rail", "tram", "funicular") and t.get("usage") != "tourism" and not t.get("railway:preserved")),
    "snelweg": ("Oprit autosnelweg", "vervoer", lambda t: t.get("highway") == "motorway_junction"),
    "gemeentehuis": ("Gemeentehuis", "dagelijks leven", lambda t: t.get("amenity") == "townhall" and t.get("townhall:type") not in ("district", "village")),
}
WINKEL = {"convenience": "buurtwinkel", "greengrocer": "groenteboer", "bakery": "bakker", "butcher": "slager", "general": "dorpswinkel",
          "deli": "delicatessen", "dairy": "zuivel", "pasta": "verse pasta", "farm": "boerderijwinkel"}
GROEPEN = ["zorg", "winkels", "dagelijks leven", "scholen", "vervoer"]


MIUR_SOORT = {"SCUOLA INFANZIA": "kleuterschool", "SCUOLA PRIMARIA": "basisschool", "SCUOLA PRIMO GRADO": "middelbare_school"}
MIUR_KENMERK_OK = {"NORMALE", "DI MONTAGNA", "ISOLANO", "SLOVENO", "ANNESSO A CONVITTO", "ANNESSO A ISTITUTO", "SCUOLA ANNESSA", "CONVITTO ANNESSO"}


def _woorden(s: str) -> set:
    import re
    stop = {"via", "viale", "piazza", "scuola", "sc", "prim", "inf", "infanzia", "primaria", "di", "del", "della", "dei", "de", "n", "snc",
            "istituto", "comprensivo", "ic", "statale", "sec", "secondaria", "primo", "grado", "e", "la", "il", "lo", "le", "san", "santa"}
    return {w for w in re.findall(r"[a-z0-9]+", (s or "").lower().replace("'", " ")) if len(w) > 2 and w not in stop}


def _straat(adres: str) -> str:
    import re
    a = (adres or "").lower()
    a = re.sub(r"\b(n\.?|nr\.?|civ\.?)\s*\d.*$", "", a)
    a = re.sub(r"[\s,]+\d+[a-z/]*\s*$", "", a).replace("snc", "")
    return re.sub(r"\s+", " ", a.replace(".", ". ").replace("  ", " ")).strip(" ,")


def scholen(geom, osm_school: pd.DataFrame, straten, com_all) -> pd.DataFrame:
    """Staatsscholen uit de lijst van het ministerie van Onderwijs (MIUR), met plaats via OSM.

    Locatie: het schoolgebouw in OSM (binnen dezelfde gemeente, passende naam of als enige van die soort),
    anders de straat uit het adres, anders het midden van de gemeente (dan staat er 'locatie geschat')."""
    import csv
    x0, y0, x1, y1 = geom.bounds
    omg = com_all.cx[x0 - MARGE * 1.4:x1 + MARGE * 1.4, y0 - MARGE:y1 + MARGE]
    cat2 = pd.read_csv(ROOT / "data" / "comuni.csv", usecols=["istat", "catastale"], dtype=str).set_index("catastale").istat.to_dict()
    pol = omg.set_index("PRO_COM_T")
    straat_boom = STRtree([g for g, _ in straten])
    if len(osm_school):
        og = gpd.GeoDataFrame(osm_school, geometry=gpd.points_from_xy(osm_school.lon, osm_school.lat), crs=4326)
        osm_school = gpd.sjoin(og, omg[["PRO_COM_T", "geometry"]], predicate="within", how="left").drop(columns=["geometry", "index_right"])
    rijen = []
    with open(RAW / "scuole.csv", encoding="utf-8", errors="replace") as f:
        for r in csv.DictReader(f):
            ist = cat2.get(r["CODICECOMUNESCUOLA"])
            if ist not in pol.index or r["DESCRIZIONECARATTERISTICASCUOLA"] not in MIUR_KENMERK_OK:
                continue
            tg = r["DESCRIZIONETIPOLOGIAGRADOISTRUZIONESCUOLA"]
            soort = MIUR_SOORT.get(tg) or ("bovenbouw" if any(w in tg for w in ("LICEO", "IST ", "ISTITUTO TECNICO", "ISTITUTO PROF", "ISTITUTO SUPERIORE", "ISTITUTO D'ARTE", "SCUOLA MAGISTRALE")) and "COMPRENSIVO" not in tg else None)
            if not soort:
                continue
            g = pol.geometry[ist]
            kand = osm_school[osm_school.PRO_COM_T == ist]
            kand = kand[kand.kleuter == (soort == "kleuterschool")]
            lat = lon = None
            locatie = ""
            if len(kand):
                woorden = _woorden(r["DENOMINAZIONESCUOLA"]) | _woorden(r["INDIRIZZOSCUOLA"])
                score = kand.apply(lambda k: len(woorden & (_woorden(k.naam) | _woorden(k.adres))), axis=1)
                if score.max() > 0:
                    k = kand.loc[score.idxmax()]
                    lat, lon, locatie = k.lat, k.lon, "schoolgebouw in OpenStreetMap"
                elif len(kand) == 1:
                    k = kand.iloc[0]
                    lat, lon, locatie = k.lat, k.lon, "schoolgebouw in OpenStreetMap"
            if lat is None:
                st = _straat(r["INDIRIZZOSCUOLA"])
                hits = [i for i in straat_boom.query(g) if straten[i][1].lower() == st and straten[i][0].intersects(g)]
                if hits:
                    p = straten[hits[0]][0].interpolate(0.5, normalized=True)
                    lat, lon, locatie = p.y, p.x, "midden van de straat uit het adres"
            if lat is None:
                p = g.representative_point()
                lat, lon, locatie = p.y, p.x, "locatie geschat (midden van de gemeente)"
            rijen.append({"soort": soort, "naam": r["DENOMINAZIONESCUOLA"].title(), "adres": r["INDIRIZZOSCUOLA"].title(),
                          "plaats": r["DESCRIZIONECOMUNE"].title(), "lat": lat, "lon": lon,
                          "bron": "Ministero dell'Istruzione, anagrafe scuole statali " + r["ANNOSCOLASTICO"][:4] + "/" + r["ANNOSCOLASTICO"][4:],
                          "osm": "", "extra": tg.title() + "; " + locatie})
    m = pd.DataFrame(rijen)
    # kleuterscholen in OSM die niet bij een staatsschool horen (vaak een parochie- of gemeentelijke school)
    kl = osm_school[osm_school.kleuter].copy()
    if len(m):
        mk = m[m.soort == "kleuterschool"]
        ver = [min([((a - x) ** 2 + ((b - y) * 0.7) ** 2) ** 0.5 * 111_000 for x, y in zip(mk.lat, mk.lon)] or [1e9]) for a, b in zip(kl.lat, kl.lon)]
        kl = kl[np.array(ver) > 150]
    kl = kl.drop(columns=["PRO_COM_T"], errors="ignore").assign(soort="kleuterschool", bron="OpenStreetMap (geen staatsschool, bijvoorbeeld een parochie- of gemeentelijke school)", extra="")
    return pd.concat([m, kl.drop(columns=["kleuter"])], ignore_index=True)


def gemeente(istat: str):
    com = gpd.read_file(COM, encoding="utf-8").to_crs(4326)
    com = com[com.PRO_COM_T == istat]
    if com.empty:
        raise SystemExit(f"Onbekende ISTAT-code {istat}")
    return com.iloc[0]


def omgeving(istat: str, geom) -> Path:
    """OSM-uitsnede rond de gemeente, gefilterd op wat het paspoort nodig heeft."""
    PW.mkdir(parents=True, exist_ok=True)
    js = PW / f"{istat}.geojsonseq"
    if js.exists():
        return js
    x0, y0, x1, y1 = geom.bounds
    bb = f"{x0 - MARGE * 1.4:.4f},{y0 - MARGE:.4f},{x1 + MARGE * 1.4:.4f},{y1 + MARGE:.4f}"
    a, f = PW / f"{istat}-omgeving.osm.pbf", PW / f"{istat}-filter.osm.pbf"
    print("  OSM-uitsnede", bb)
    subprocess.run(["osmium", "extract", "-O", "-b", bb, str(OSM_PBF), "-o", str(a)], check=True)
    subprocess.run(["osmium", "tags-filter", "-O", str(a), "nwr/amenity", "nwr/shop", "nwr/healthcare", "nwr/building",
                    "w/highway", "nwr/railway=station,halt", "n/highway=motorway_junction", "-o", str(f)], check=True)
    subprocess.run(["osmium", "export", "-O", "-f", "geojsonseq", "-a", "type,id", str(f), "-o", str(js)], check=True)
    a.unlink()
    f.unlink()
    return js


def lees_osm(js: Path, geom):
    """Gebouwen binnen de gemeente, voorzieningen per soort en straten met een naam."""
    from shapely.prepared import prep
    binnen = prep(geom)
    x0, y0, x1, y1 = geom.bounds
    gebouwen, poi, straten, scholen_osm = [], [], [], []
    with open(js, encoding="utf-8") as f:
        for regel in f:
            regel = regel.lstrip("\x1e").strip()
            if not regel:
                continue
            ft = json.loads(regel)
            t = ft["properties"]
            g = ft["geometry"]
            if t.get("highway") and g["type"] == "LineString" and t.get("name") and t.get("highway") != "motorway_junction":
                straten.append((shape(g), t["name"]))
                continue
            if t.get("building") and not t.get("amenity") and not t.get("shop"):
                if t["building"] in GEEN_WONING:
                    continue
                c = g["coordinates"]
                while isinstance(c[0], list):
                    c = c[0]
                if not (x0 <= c[0] <= x1 and y0 <= c[1] <= y1):
                    continue
                pt = shape(g).centroid
                if binnen.contains(pt):
                    gebouwen.append((pt.x, pt.y))
                continue
            if t.get("amenity") in ("school", "kindergarten"):
                s = shape(g)
                pt = s if s.geom_type == "Point" else s.representative_point()
                scholen_osm.append({"naam": t.get("name") or "", "adres": " ".join(x for x in (t.get("addr:street"), t.get("addr:housenumber")) if x),
                                    "plaats": t.get("addr:city") or "", "lat": pt.y, "lon": pt.x, "osm": f'{t.get("@type", "")[:1]}{t.get("@id", "")}',
                                    "kleuter": t.get("amenity") == "kindergarten"})
                continue
            for soort, (_, _, toets) in SOORTEN.items():
                if toets and toets(t):
                    s = shape(g)
                    pt = s if s.geom_type == "Point" else s.representative_point()
                    adres = " ".join(x for x in (t.get("addr:street"), t.get("addr:housenumber")) if x)
                    poi.append({"soort": soort, "naam": t.get("name") or t.get("brand") or t.get("operator") or "",
                                "adres": adres, "plaats": t.get("addr:city") or "", "lat": pt.y, "lon": pt.x,
                                "bron": "OpenStreetMap", "osm": f'{t.get("@type", "")[:1]}{t.get("@id", "")}',
                                "extra": t.get("ref") if soort == "snelweg" else WINKEL.get(t.get("shop"), "") if soort == "winkel" else ""})
    return gebouwen, pd.DataFrame(poi), straten, pd.DataFrame(scholen_osm)


def officieel(geom) -> pd.DataFrame:
    """Apotheken (ministerie van Volksgezondheid) en ziekenhuizen met spoedeisende hulp (lijst van de verkenner)."""
    x0, y0, x1, y1 = geom.bounds
    bb = lambda d: d[(d.lat.between(y0 - MARGE, y1 + MARGE)) & (d.lon.between(x0 - MARGE * 1.4, x1 + MARGE * 1.4))]
    f = pd.read_csv(RAW / "salute" / "farmacie.csv", sep=";", dtype=str)
    f = f[(f.data_fine_validita.isin(["-", ""])) | f.data_fine_validita.isna()]
    f["lat"] = pd.to_numeric(f.latitudine.str.replace(",", "."), errors="coerce")
    f["lon"] = pd.to_numeric(f.longitudine.str.replace(",", "."), errors="coerce")
    f = bb(f.dropna(subset=["lat", "lon"]))
    disp = f.descrizione_tipologia.fillna("").str.lower().str.contains("dispensar") | f.descrizione_farmacia.str.upper().str.startswith("DISPENSARIO")
    ap = pd.DataFrame({"soort": "apotheek", "naam": f.descrizione_farmacia.str.title(), "adres": f.indirizzo.str.strip().replace({"-": ""}),
                       "plaats": f.comune.str.title() + np.where(f.frazione.isin(["-", ""]) | f.frazione.isna(), "", " (" + f.frazione.fillna("").str.title() + ")"),
                       "lat": f.lat, "lon": f.lon, "bron": "Ministero della Salute, elenco farmacie", "osm": "",
                       "extra": np.where(disp, "dispensario: kleine apotheekpost, vaak beperkte openingstijden", "")})
    z = pd.read_csv(WORK / "ziekenhuizen.csv", dtype=str, keep_default_na=False)
    z = z[z.uitgesloten == ""]
    z["lat"], z["lon"] = pd.to_numeric(z.lat, errors="coerce"), pd.to_numeric(z.lon, errors="coerce")
    z = bb(z.dropna(subset=["lat", "lon"]))
    zh = pd.DataFrame({"soort": "spoedeisende_hulp", "naam": z.naam, "adres": z.adres.str.strip().str.title(), "plaats": "",
                       "lat": z.lat, "lon": z.lon, "bron": "Ministero della Salute (strutture di ricovero) en OpenStreetMap", "osm": "", "extra": ""})
    return pd.concat([ap, zh], ignore_index=True)


def herkomst(gebouwen, geom, vak_m: float = 100):
    """Bewoonde punten: gebouwen per vakje van 100 x 100 m, met het aantal gebouwen als gewicht."""
    if not gebouwen:   # geen gebouwen in OSM: punten op een raster over de hele gemeente
        x0, y0, x1, y1 = geom.bounds
        pts = [(x, y) for x in np.arange(x0, x1, 0.004) for y in np.arange(y0, y1, 0.003) if geom.contains(Point(x, y))]
        return pd.DataFrame({"lon": [p[0] for p in pts], "lat": [p[1] for p in pts], "gebouwen": 1})
    g = pd.DataFrame(gebouwen, columns=["lon", "lat"])
    ky = vak_m / 111_000
    kx = vak_m / (111_000 * np.cos(np.radians(g.lat.mean())))
    g["vak"] = (g.lon // kx).astype(int).astype(str) + "_" + (g.lat // ky).astype(int).astype(str)
    return g.groupby("vak").agg(lon=("lon", "mean"), lat=("lat", "mean"), gebouwen=("lon", "size")).reset_index(drop=True)


def wgem_mediaan(v, w):
    o = np.argsort(v)
    v, w = np.asarray(v)[o], np.asarray(w)[o]
    return float(v[np.searchsorted(np.cumsum(w), w.sum() / 2)])


def rijtijden(pts: pd.DataFrame, poi: pd.DataFrame, n_kand: int = 6):
    """Per bewoond punt de kortste rijtijd (minuten) naar elke soort, plus welk doel dat is."""
    from scipy.spatial import cKDTree
    src = list(zip(pts.lat, pts.lon))
    uit = {}
    with routing.Server() as srv:
        for soort in SOORTEN:
            d = poi[poi.soort == soort].reset_index(drop=True)
            if d.empty:
                continue
            k = min(n_kand, len(d))
            _, idx = cKDTree(routing._xyz(d.lat.values, d.lon.values)).query(routing._xyz(pts.lat.values, pts.lon.values), k=k)
            kand = sorted(set(np.asarray(idx).reshape(-1).tolist()))
            dst = [(d.lat[j], d.lon[j]) for j in kand]
            coords = ";".join(f"{lo:.6f},{la:.6f}" for la, lo in src + dst)
            r = srv.s.get(f"{srv.url}/table/v1/driving/{coords}", timeout=120, params={
                "sources": ";".join(map(str, range(len(src)))),
                "destinations": ";".join(map(str, range(len(src), len(src) + len(dst)))), "annotations": "duration,distance"})
            r.raise_for_status()
            j = r.json()
            dur = np.array([[np.nan if v is None else v for v in rij] for rij in j["durations"]]) / 60
            dis = np.array([[np.nan if v is None else v for v in rij] for rij in j["distances"]]) / 1000
            best = np.nanargmin(dur, axis=1)
            uit[soort] = {"min": dur[np.arange(len(src)), best], "km": dis[np.arange(len(src)), best],
                          "doel": [kand[b] for b in best], "poi": d}
    return uit


def luchthavens(pts: pd.DataFrame, w) -> list:
    """Rijtijd vanaf alle bewoonde punten naar de dichtstbijzijnde luchthaven met lijnvluchten (Assaeroporti 2025,
    minstens 50.000 passagiers) en naar de dichtstbijzijnde met het hele jaar een directe vlucht naar Nederland of België."""
    from scipy.spatial import cKDTree
    lh = json.loads((ROOT / "config" / "luchthavens.json").read_text(encoding="utf-8"))
    naam = {v: k.replace("(^)", "").strip() for k, v in lh["iata_per_naam"].items()}
    poi = pd.read_csv(WORK / "osm-poi.csv", dtype=str, keep_default_na=False)
    poi = poi[(poi.cat == "luchthaven") & poi.iata.isin(naam)].copy()
    poi["lat"], poi["lon"] = poi.lat.astype(float), poi.lon.astype(float)
    poi = poi.sort_values("km2", key=lambda x: pd.to_numeric(x, errors="coerce"), ascending=False).drop_duplicates("iata").reset_index(drop=True)
    uit = []
    with routing.Server() as srv:
        for soort, d in (("lijnvluchten", poi), ("jaarrond_nl_be", poi[poi.iata.map(lambda i: lh["heel_jaar"].get(i) is True)].reset_index(drop=True))):
            _, idx = cKDTree(routing._xyz(d.lat.values, d.lon.values)).query(routing._xyz(pts.lat.values, pts.lon.values), k=min(4, len(d)))
            kand = sorted(set(np.asarray(idx).reshape(-1).tolist()))
            src = list(zip(pts.lat, pts.lon))
            coords = ";".join(f"{lo:.6f},{la:.6f}" for la, lo in src + [(d.lat[k], d.lon[k]) for k in kand])
            j = srv.s.get(f"{srv.url}/table/v1/driving/{coords}", timeout=120, params={
                "sources": ";".join(map(str, range(len(src)))), "destinations": ";".join(map(str, range(len(src), len(src) + len(kand)))),
                "annotations": "duration,distance"}).json()
            dur = np.array([[np.nan if v is None else v for v in r] for r in j["durations"]]) / 60
            dis = np.array([[np.nan if v is None else v for v in r] for r in j["distances"]]) / 1000
            # de luchthaven die voor de meeste gebouwen het snelst is, met de rijtijd daarheen vanaf alle punten
            best = np.nanargmin(dur, axis=1)
            vaak = int(pd.Series(best).value_counts().idxmax())
            for volg, kol in enumerate(np.argsort(np.nanmedian(dur, axis=0))[:3]):
                m, km = dur[:, kol], dis[:, kol]
                ok = ~np.isnan(m)
                r = d.iloc[kand[kol]]
                vb = lh["verbindingen"].get(r.iata, {})
                uit.append({"soort": soort, "volgorde": volg, "iata": r.iata, "naam": naam[r.iata], "osm_naam": r.naam,
                            "min": round(float(np.nanmin(m)), 1), "mediaan": round(wgem_mediaan(m[ok], w[ok]), 1), "max": round(float(np.nanmax(m)), 1),
                            "km_mediaan": round(wgem_mediaan(km[ok], w[ok]), 1), "vaakst_snelst": bool(kol == vaak),
                            "jaarrond_nl_be": lh["heel_jaar"].get(r.iata) is True, "nl": vb.get("nl", []), "be": vb.get("be", [])})
    return uit


def agentschap(istat: str, straten, com_all, mid) -> dict | None:
    """Bevoegd kantoor van de Agenzia delle Entrate (config/agenzia_entrate.json), met rijtijd vanaf het midden."""
    cfg = json.loads((ROOT / "config" / "agenzia_entrate.json").read_text(encoding="utf-8"))
    a = cfg["comuni"].get(istat)
    if not a:
        return None
    a = dict(a)
    for k in ("fiscaal", "successies", "kadaster"):
        u = a.get(k)
        if not u:
            continue
        u = a[k] = dict(cfg["uffici"][u])
        g = com_all[com_all.PRO_COM_T == u["istat"]].geometry
        st = _straat(u["adres"])
        hits = [s for s, n in straten if n.lower() == st and len(g) and s.intersects(g.iloc[0])] if len(g) else []
        p = hits[0].interpolate(0.5, normalized=True) if hits else (g.iloc[0].representative_point() if len(g) else None)
        u["locatie"] = "straat uit het adres" if hits else "midden van de gemeente (geschat)"
        if p is not None:
            with routing.Server() as srv:
                j = srv.s.get(f"{srv.url}/route/v1/driving/{mid[1]:.6f},{mid[0]:.6f};{p.x:.6f},{p.y:.6f}", params={"overview": "false"}, timeout=60).json()
            u["min_midden"] = round(j["routes"][0]["duration"] / 60)
            u["km_midden"] = round(j["routes"][0]["distance"] / 1000, 1)
    a["bron"] = cfg["bron"]
    a["peildatum"] = cfg["peildatum"]
    return a


def adres_aanvullen(poi: pd.DataFrame, straten, com_all) -> pd.DataFrame:
    """Ontbrekend adres: dichtstbijzijnde straat met naam. Plaats: de gemeente waarin het punt ligt."""
    boom = STRtree([s for s, _ in straten])
    sidx = com_all.sindex
    for i, r in poi.iterrows():
        p = Point(r.lon, r.lat)
        if not r.adres and straten:
            j = boom.nearest(p)
            if straten[j][0].distance(p) * 111_000 < 250:
                poi.at[i, "adres"] = "nabij " + straten[j][1]
        if not r.plaats:
            hit = [k for k in sidx.query(p) if com_all.geometry.iloc[k].contains(p)]
            if hit:
                c = com_all.iloc[hit[0]]
                poi.at[i, "plaats"] = c.COMUNE
    return poi


def paspoort(istat: str) -> dict:
    t0 = time.time()
    com_all = gpd.read_file(COM, encoding="utf-8")[["PRO_COM_T", "COMUNE", "geometry"]].to_crs(4326)
    rij = com_all[com_all.PRO_COM_T == istat].iloc[0]
    geom = rij.geometry
    js = omgeving(istat, geom)
    gebouwen, poi_osm, straten, osm_school = lees_osm(js, geom)
    print(f"  OSM gelezen ({time.time() - t0:.0f} s): {len(straten)} straten, {len(osm_school)} scholen")
    off = pd.concat([officieel(geom), scholen(geom, osm_school, straten, com_all)], ignore_index=True)
    # OSM-apotheken en -ziekenhuizen niet dubbel: de officiële lijsten gaan voor
    poi = pd.concat([off, poi_osm[~poi_osm.soort.isin(["apotheek", "spoedeisende_hulp"])]], ignore_index=True)
    print(f"  officiële lijsten klaar ({time.time() - t0:.0f} s)")
    pts = herkomst(gebouwen, geom)
    print(f"  {len(gebouwen)} gebouwen, {len(pts)} bewoonde punten, {len(poi)} voorzieningen in de omgeving")
    rt = rijtijden(pts, poi)

    # voorzieningen in de lijst: alles binnen de gemeente, en per soort de dichtstbijzijnde (die het vaakst het
    # dichtstbij is) plus de volgende twee vanaf het midden van de bewoonde punten
    binnen = poi[[geom.contains(Point(x, y)) for x, y in zip(poi.lon, poi.lat)]].copy()
    binnen["in_gemeente"] = True
    lijst = [binnen]
    soorten = []
    w = pts.gebouwen.values
    for soort, (label, groep, _) in SOORTEN.items():
        if soort not in rt:
            soorten.append({"id": soort, "label": label, "groep": groep, "geen": True})
            continue
        r = rt[soort]
        m = r["min"]
        ok = ~np.isnan(m)
        doel_vaak = pd.Series(np.array(r["doel"])[ok]).value_counts()
        d = r["poi"]
        top = d.loc[doel_vaak.index[:3]].copy()
        top["in_gemeente"] = [geom.contains(Point(x, y)) for x, y in zip(top.lon, top.lat)]
        lijst.append(top)
        imax, imin = int(np.nanargmax(m)), int(np.nanargmin(m))
        soorten.append({
            "id": soort, "label": label, "groep": groep,
            "min": round(float(np.nanmin(m)), 1), "mediaan": round(wgem_mediaan(m[ok], w[ok]), 1), "max": round(float(np.nanmax(m)), 1),
            "km_mediaan": round(wgem_mediaan(r["km"][ok], w[ok]), 1),
            "binnen": int(sum(geom.contains(Point(x, y)) for x, y in zip(d.lon, d.lat))),
            "dichtstbij": {"naam": d.naam[doel_vaak.index[0]], "aandeel": round(doel_vaak.iloc[0] / ok.sum() * 100)},
            "punt_max": [round(pts.lat[imax], 5), round(pts.lon[imax], 5)], "punt_min": [round(pts.lat[imin], 5), round(pts.lon[imin], 5)],
        })
    print(f"  rijtijden klaar ({time.time() - t0:.0f} s)")
    lijst = pd.concat(lijst, ignore_index=True).drop_duplicates(subset=["soort", "lat", "lon"])
    lijst = adres_aanvullen(lijst.reset_index(drop=True), straten, com_all)
    # rijtijd vanaf het gewogen midden van de bewoonde punten naar elk item in de lijst
    mid = (float(np.average(pts.lat, weights=w)), float(np.average(pts.lon, weights=w)))
    with routing.Server() as srv:
        coords = ";".join(f"{lo:.6f},{la:.6f}" for la, lo in [mid, *zip(lijst.lat, lijst.lon)])
        j = srv.s.get(f"{srv.url}/table/v1/driving/{coords}", timeout=120, params={"sources": "0", "annotations": "duration,distance"}).json()
    lijst["min_midden"] = [None if v is None else round(v / 60) for v in j["durations"][0][1:]]
    lijst["km_midden"] = [None if v is None else round(v / 1000, 1) for v in j["distances"][0][1:]]
    lijst = lijst.sort_values(["soort", "min_midden"])
    lucht = luchthavens(pts, w)
    ade = agentschap(istat, straten, com_all, mid)
    print(f"  luchthavens en Agenzia klaar ({time.time() - t0:.0f} s)")
    uit = {
        "istat": istat, "naam": rij.COMUNE, "oppervlakte_km2": round(gpd.GeoSeries([geom], crs=4326).to_crs(3035).area.iloc[0] / 1e6, 2),
        "gebouwen": len(gebouwen), "punten": len(pts), "midden": [round(mid[0], 5), round(mid[1], 5)],
        "bronnen": {
            "gebouwen en voorzieningen": "OpenStreetMap-bijdragers (ODbL), uitsnede " + time.strftime("%Y-%m", time.localtime(OSM_PBF.stat().st_mtime)),
            "apotheken": "Ministero della Salute, elenco farmacie (open data)",
            "spoedeisende hulp": "Ministero della Salute, strutture di ricovero, gecontroleerd met OpenStreetMap",
            "scholen": "Ministero dell'Istruzione, anagrafe scuole statali (alleen staatsscholen); kleuterscholen aangevuld uit OpenStreetMap",
            "gemeentegrens": "ISTAT, confini amministrativi 1 gennaio 2026",
            "rijtijden": "OSRM op het OSM-wegennet, auto, zonder file",
            "luchthavens": "Assaeroporti 2025 (lijnvluchten: minstens 50.000 passagiers); jaarrond naar Nederland of België volgens Bijlage A van de gids",
            "Agenzia delle Entrate": "agenziaentrate.gov.it, Trova l'ufficio",
        },
        "soorten": soorten,
        "luchthavens": lucht,
        "agenzia_entrate": ade,
        "voorzieningen": json.loads(lijst.drop(columns=["osm"]).to_json(orient="records", force_ascii=False)),
        "punten_lijst": pts.round(5).to_dict(orient="records"),
    }
    UIT.mkdir(parents=True, exist_ok=True)
    (UIT / f"{istat}.json").write_text(json.dumps(uit, ensure_ascii=False, indent=1), encoding="utf-8")
    print(f"  klaar in {time.time() - t0:.0f} s: data/paspoort/{istat}.json")
    return uit


if __name__ == "__main__":
    paspoort(sys.argv[1] if len(sys.argv) > 1 else "018036")
