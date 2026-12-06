"""Voorbeeldpagina van een gemeentepaspoort (stap 1) uit data/paspoort/<istat>.json.

Gebruik:  python pipeline/paspoort_html.py 018036   ->  data/paspoort/018036.html
"""
import html
import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
GROEP_KLEUR = {"zorg": "teal", "winkels": "bruin", "dagelijks leven": "roze", "scholen": "oker", "vervoer": "blauw"}
GROEP_TITEL = {"zorg": "Zorg", "winkels": "Boodschappen", "dagelijks leven": "Dagelijks leven", "scholen": "Scholen en opvang", "vervoer": "Vervoer"}
SCHAAL = 60   # minuten op de balk


def e(s) -> str:
    return html.escape("" if s is None else str(s))


def minuten(v) -> str:
    if v is None:
        return "-"
    return "minder dan 1 min" if v < 1 else f"{round(v)} min"


def balk(s, schaal: int = SCHAAL) -> str:
    a, m, b = (min(s[k], schaal) / schaal * 100 for k in ("min", "mediaan", "max"))
    meer = " pv-balk-meer" if s["max"] > schaal else ""
    return (f'<span class="rb{meer}" aria-hidden="true"><i class="rb-band" style="left:{a:.1f}%;width:{max(b - a, 0.8):.1f}%"></i>'
            f'<i class="rb-med" style="left:{m:.1f}%"></i></span>')


def maak(istat: str) -> Path:
    d = json.loads((ROOT / "data" / "paspoort" / f"{istat}.json").read_text(encoding="utf-8"))
    vz = d["voorzieningen"]
    h = []
    h.append(f'<p class="terug"><a href="../../#/gemeente/{e(istat)}">Terug naar de Italië-Verkenner</a></p>')
    h.append(f'<header class="kop"><h1><span class="t1">Paspoort</span> <span class="t2">{e(d["naam"])}</span></h1>'
             f'<p class="sub">Rijtijden, voorzieningen, luchthavens en belastingkantoor</p></header>')
    h.append(f'<section class="blok b-groen"><h2>Hoe is dit berekend?</h2>'
             f'<p>{e(d["naam"])} beslaat {str(d["oppervlakte_km2"]).replace(".", ",")} km². In OpenStreetMap staan binnen de gemeentegrens '
             f'{d["gebouwen"]} gebouwen waar mensen kunnen wonen (schuren, stallen, garages en bedrijfshallen niet meegeteld). '
             f'Die zijn samengevoegd tot {d["punten"]} punten van 100 bij 100 meter. Vanaf elk punt is met de auto de rijtijd naar de '
             f'dichtstbijzijnde voorziening van elke soort uitgerekend, zonder file.</p>'
             f'<ul><li><b>Kortst</b>: vanaf het gunstigste punt in de gemeente.</li>'
             f'<li><b>Gewoon</b>: de helft van de gebouwen zit sneller, de andere helft langzamer (mediaan).</li>'
             f'<li><b>Langst</b>: vanaf het afgelegenste bewoonde punt, vaak een losse boerderij.</li></ul>'
             f'<p class="noot">Op de balk loopt de band van kortst tot langst; het streepje is de gewone rijtijd. Schaal 0 tot {SCHAAL} minuten.</p></section>')
    for g in ["zorg", "winkels", "dagelijks leven", "scholen", "vervoer"]:
        rijen = [s for s in d["soorten"] if s["groep"] == g]
        h.append(f'<section class="blok b-{GROEP_KLEUR[g]}"><h2>{GROEP_TITEL[g]}</h2><table class="rt"><thead><tr><th>Voorziening</th>'
                 f'<th class="r">Kortst</th><th class="r">Gewoon</th><th class="r">Langst</th><th class="balkkol">0 tot {SCHAAL} min</th></tr></thead><tbody>')
        for s in rijen:
            if s.get("geen"):
                h.append(f'<tr><th>{e(s["label"])}</th><td colspan="4" class="noot">Niet gevonden binnen ongeveer 45 km.</td></tr>')
                continue
            binnen = f'{s["binnen"]} in de gemeente' if s["binnen"] else "geen in de gemeente"
            h.append(f'<tr><th>{e(s["label"])}<small>{binnen}; meestal het dichtstbij: {e(s["dichtstbij"]["naam"]) or "zonder naam"}'
                     f' ({s["dichtstbij"]["aandeel"]}% van de punten), gewoon {str(s["km_mediaan"]).replace(".", ",")} km</small></th>'
                     f'<td class="r" data-l="Kortst">{minuten(s["min"])}</td><td class="r sterk" data-l="Gewoon">{minuten(s["mediaan"])}</td>'
                     f'<td class="r" data-l="Langst">{minuten(s["max"])}</td><td class="balkkol">{balk(s)}</td></tr>')
        h.append('</tbody></table></section>')
    # luchthavens
    lh = d.get("luchthavens") or []
    if lh:
        h.append('<section class="blok b-blauw"><h2>Luchthavens</h2><p class="noot">Rijtijd met de auto vanaf de bewoonde punten, zonder file. '
                 'Kortst, gewoon en langst zoals hierboven; de balk loopt hier van 0 tot 150 minuten.</p>')
        for soort, titel in (("lijnvluchten", "Dichtstbijzijnde luchthavens met lijnvluchten"),
                             ("jaarrond_nl_be", "Dichtstbijzijnde luchthavens met het hele jaar een directe vlucht naar Nederland of België")):
            rij = [x for x in lh if x["soort"] == soort]
            h.append(f'<h3>{titel}</h3><table class="rt"><thead><tr><th>Luchthaven</th><th class="r">Kortst</th><th class="r">Gewoon</th>'
                     f'<th class="r">Langst</th><th class="balkkol">0 tot 150 min</th></tr></thead><tbody>')
            for x in rij:
                vl = []
                if x["nl"]:
                    vl.append("naar " + ", ".join(x["nl"]))
                if x["be"]:
                    vl.append(("en " if vl else "naar ") + ", ".join(x["be"]))
                sub = f'{x["iata"]}, gewoon {str(x["km_mediaan"]).replace(".", ",")} km' + (f'; jaarrond {" ".join(vl)}' if x["jaarrond_nl_be"] and vl else
                                                                                           "; geen jaarronde vlucht naar Nederland of België" if not x["jaarrond_nl_be"] else "")
                h.append(f'<tr><th>{e(x["naam"])}<small>{e(sub)}</small></th><td class="r" data-l="Kortst">{minuten(x["min"])}</td>'
                         f'<td class="r sterk" data-l="Gewoon">{minuten(x["mediaan"])}</td><td class="r" data-l="Langst">{minuten(x["max"])}</td>'
                         f'<td class="balkkol">{balk(x, 150)}</td></tr>')
            h.append('</tbody></table>')
        h.append('</section>')
    # Agenzia delle Entrate
    ade = d.get("agenzia_entrate")
    if ade:
        h.append('<section class="blok b-oker"><h2>Agenzia delle Entrate</h2><p class="noot">Het belastingkantoor waaronder de gemeente valt. '
                 'Daar vraagt u onder meer uw codice fiscale aan en registreert u een huurcontract. Bezoek alleen op afspraak.</p><ul class="lijst">')
        for k, titel in (("fiscaal", "Belastingzaken (servizi fiscali): codice fiscale, huurcontracten, aangifte"),
                         ("successies", "Notariële akten, nalatenschappen en btw-teruggaven"), ("kadaster", "Kadaster en hypotheekregister (servizi catastali e ipotecari)")):
            u = ade.get(k)
            if not u:
                continue
            rt = f'{u["min_midden"]} min, {str(u["km_midden"]).replace(".", ",")} km' if u.get("min_midden") is not None else ""
            extra = "".join(f'<br>{e(x)}' for x in (u.get("telefono") and "Telefoon " + u["telefono"], u.get("email") and "E-mail " + u["email"], u.get("orari")) if x)
            h.append(f'<li><span class="n"><span class="noot">{titel}</span><br><b>{e(u["naam"])}</b><br>{e(u["adres"])}, {e(u.get("cap", ""))} {e(u["plaats"])}{extra}</span>'
                     f'<span class="t">{rt}</span><span class="bron">{e(ade["bron"])}, {e(ade["peildatum"])}'
                     f'{"; locatie op de kaart geschat" if "geschat" in u.get("locatie", "") else ""}</span></li>')
        h.append('</ul></section>')
    # lijst
    h.append('<section class="blok b-paars"><h2>Voorzieningen met naam en adres</h2><p class="noot">Alles wat binnen de gemeente ligt '
             '(groen gemarkeerd), en per soort de drie die vanaf de bewoonde punten het vaakst het dichtstbij zijn. '
             'Rijtijd en afstand vanaf het midden van de bebouwing. "Nabij" betekent: geen huisnummer bekend, dit is de dichtstbijzijnde straat.</p>')
    labels = {s["id"]: s["label"] for s in d["soorten"]}
    for sid, label in labels.items():
        items = [v for v in vz if v["soort"] == sid]
        if not items:
            continue
        items.sort(key=lambda v: (not v.get("in_gemeente"), v.get("min_midden") if v.get("min_midden") is not None else 999))
        h.append(f'<h3>{e(label)}</h3><ul class="lijst">')
        for v in items:
            extra = f' <span class="noot">({e(v["extra"])})</span>' if v.get("extra") and sid in ("snelweg", "winkel", "apotheek") else ""
            if v.get("extra") and v["soort"] in ("kleuterschool", "basisschool", "middelbare_school", "bovenbouw") and "geschat" in v["extra"]:
                extra = ' <span class="noot">(locatie geschat)</span>'
            rt = f'{v["min_midden"] if v["min_midden"] else "minder dan 1"} min, {str(v["km_midden"]).replace(".", ",")} km' if v.get("min_midden") is not None else ""
            h.append(f'<li class="{"in" if v.get("in_gemeente") else ""}"><span class="n"><b>{e(v["naam"]) or "<i>zonder naam</i>"}</b>{extra}'
                     f'<br>{e(v["adres"]) or "adres onbekend"}{", " + e(v["plaats"]) if v.get("plaats") else ""}</span>'
                     f'<span class="t">{rt}</span><span class="bron">{e(v["bron"])}</span></li>')
        h.append('</ul>')
    h.append('</section>')
    h.append('<section class="blok b-grijs"><h2>Bronnen</h2><ul>' + "".join(f"<li><b>{e(k)}</b>: {e(v)}</li>" for k, v in d["bronnen"].items())
             + '</ul><p class="noot">Rijtijden zijn modelberekeningen zonder verkeer, wachttijd of parkeren. Gegevens uit OpenStreetMap kunnen '
               'onvolledig zijn, vooral bij huisartsen en kleine winkels. Openingstijden staan er nog niet bij.</p></section>')
    css = """
:root{--bg:#faf8f4;--vlak:#fff;--tekst:#1f2328;--zacht:#5b6470;--lijn:#e3ded5;--groen:#1f7a4d;--rood:#c0392b;--blauw:#2563a8;--oker:#b7791f;--paars:#7a4a9c;--teal:#0f7c86;--roze:#b8457a;--bruin:#8a5a2b;--grijs:#6b7280;
--groen-z:#e6f4ec;--blauw-z:#e7f0fa;--oker-z:#fbf2e1;--paars-z:#f1eaf7;--teal-z:#e2f3f4;--roze-z:#f9e8f0;--bruin-z:#f4ece3;--grijs-z:#f1f1ef}
@media (prefers-color-scheme:dark){:root{--bg:#16181b;--vlak:#1f2226;--tekst:#ecebe8;--zacht:#a3a9b1;--lijn:#33373d;--groen:#5cc08a;--rood:#ef7a6c;--blauw:#74a8e6;--oker:#e2b25a;--paars:#b590d6;--teal:#5fc4cc;--roze:#e48bb3;--bruin:#cf9d6c;--grijs:#9ca3af;
--groen-z:#1a2e23;--blauw-z:#1b2736;--oker-z:#33291a;--paars-z:#2a2133;--teal-z:#172e30;--roze-z:#33202a;--bruin-z:#2f251c;--grijs-z:#24272b}}
*{box-sizing:border-box}.terug{margin:0 0 8px;font-size:.9rem}.terug a{color:var(--blauw)}body{margin:0;background:var(--bg);color:var(--tekst);font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
main{max-width:860px;margin:0 auto;padding:16px 16px 60px}
.kop{position:relative;padding:8px 0 18px;margin-bottom:16px}.kop::after{content:"";position:absolute;left:0;right:0;bottom:0;height:5px;border-radius:3px;background:linear-gradient(90deg,#1f8f4e 0 33.3%,#f4f1ea 33.3% 66.6%,#ce2b37 66.6%)}
h1{font-size:clamp(1.9rem,7vw,2.6rem);line-height:1.1;margin:0;font-weight:800}.t1{color:var(--groen)}.t2{color:var(--rood)}.sub{margin:4px 0 0;color:var(--zacht)}
.blok{--k:var(--groen);--kz:var(--groen-z);background:var(--kz);border-left:6px solid var(--k);border-radius:12px;padding:12px 14px;margin:14px 0}
.blok h2{color:var(--k);font-size:1.2rem;margin:0 0 8px}.blok h3{color:var(--k);font-size:1rem;margin:14px 0 4px}
.b-blauw{--k:var(--blauw);--kz:var(--blauw-z)}.b-oker{--k:var(--oker);--kz:var(--oker-z)}.b-paars{--k:var(--paars);--kz:var(--paars-z)}.b-teal{--k:var(--teal);--kz:var(--teal-z)}
.b-roze{--k:var(--roze);--kz:var(--roze-z)}.b-bruin{--k:var(--bruin);--kz:var(--bruin-z)}.b-grijs{--k:var(--grijs);--kz:var(--grijs-z)}
.noot{color:var(--zacht);font-size:.88rem}
table.rt{width:100%;border-collapse:collapse;font-size:.93rem}.rt th,.rt td{text-align:left;padding:7px 6px;border-top:1px solid var(--lijn);vertical-align:middle}
.rt thead th{border-top:0;font-size:.8rem;color:var(--zacht);font-weight:600}.rt th small{display:block;font-weight:400;color:var(--zacht);font-size:.8rem}
.rt .r{text-align:right;white-space:nowrap;font-variant-numeric:tabular-nums}.rt .sterk{font-weight:700;color:var(--k)}.balkkol{width:28%}
.rb{position:relative;display:block;height:12px;background:var(--vlak);border-radius:6px}.rb-band{position:absolute;top:0;bottom:0;background:var(--k);opacity:.45;border-radius:6px}
.rb-med{position:absolute;top:-3px;bottom:-3px;width:3px;margin-left:-1px;background:var(--k);border-radius:2px}.pv-balk-meer::after{content:"\\203A";position:absolute;right:2px;top:-6px;color:var(--k);font-weight:700}
ul.lijst{list-style:none;margin:0;padding:0}.lijst li{display:grid;grid-template-columns:1fr auto;gap:2px 12px;padding:8px 10px;background:var(--vlak);border-radius:8px;margin:6px 0;border-left:4px solid var(--lijn)}
.lijst .n{min-width:0;overflow-wrap:anywhere}.lijst li.in{border-left-color:var(--groen)}.lijst .t{white-space:nowrap;font-variant-numeric:tabular-nums;color:var(--paars);font-weight:600}.lijst .bron{grid-column:1/-1;font-size:.75rem;color:var(--zacht)}
@media (max-width:600px){.rt thead{display:none}.rt tr{display:grid;grid-template-columns:repeat(3,1fr);gap:2px 8px;padding:8px 0;border-top:1px solid var(--lijn)}
.rt th,.rt td{border:0;padding:0}.rt tr>th,.rt td.balkkol,.rt td[colspan]{grid-column:1/-1}.rt .r{text-align:left}.rt td.r::before{content:attr(data-l) " ";display:block;font-size:.75rem;color:var(--zacht);font-weight:400}.balkkol{width:auto;padding-top:6px!important}}
"""
    uit = ROOT / "data" / "paspoort" / f"{istat}.html"
    uit.write_text(f'<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
                   f'<title>Paspoort {e(d["naam"])}</title><style>{css}</style></head><body><main>{"".join(h)}</main></body></html>', encoding="utf-8")
    return uit


if __name__ == "__main__":
    print(maak(sys.argv[1] if len(sys.argv) > 1 else "018036"))
