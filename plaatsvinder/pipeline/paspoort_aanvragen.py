"""Gemeentepaspoorten maken voor de aanvragen uit de verkenner.

Gebruik:
    python pipeline/paspoort_aanvragen.py paspoort-aanvragen.txt     (bestand van statistiek.php, één ISTAT-code per regel)
    python pipeline/paspoort_aanvragen.py 018036 018110              (of losse ISTAT-codes)

Per gemeente: rekenen (pipeline/paspoort.py), pagina maken (pipeline/paspoort_html.py) en de pagina kopiëren naar
web/data/paspoort/<istat>.html. Zet daarna de map web/data/paspoort/ op de server; de verkenner toont dan
"Bekijk het paspoort" op de gemeentepagina.

Nodig: Docker (routeplanner OSRM), data/raw/osm/italy-latest.osm.pbf en data/work/osrm/ (zie README).
Het bevoegde kantoor van de Agenzia delle Entrate staat in config/agenzia_entrate.json; ontbreekt een gemeente
daar, dan meldt het script dat en laat het paspoort dat blok weg.
"""
import json
import shutil
import subprocess
import sys
import time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).parent))
import paspoort  # noqa: E402
import paspoort_html  # noqa: E402

ROOT = Path(__file__).resolve().parent.parent
WEB = ROOT / "web" / "data" / "paspoort"


def codes(args: list[str]) -> list[str]:
    uit = []
    for a in args:
        p = Path(a)
        regels = p.read_text(encoding="utf-8").split() if p.is_file() else [a]
        uit += [r.strip() for r in regels if r.strip().isdigit() and len(r.strip()) == 6]
    return list(dict.fromkeys(uit))


def main(args: list[str]) -> None:
    lijst = codes(args)
    if not lijst:
        raise SystemExit(__doc__)
    if subprocess.run(["docker", "info"], capture_output=True).returncode != 0:
        raise SystemExit("Docker draait niet. Start Docker en probeer opnieuw.")
    ade = json.loads((ROOT / "config" / "agenzia_entrate.json").read_text(encoding="utf-8"))["comuni"]
    WEB.mkdir(parents=True, exist_ok=True)
    klaar, fout, zonder_ade = [], [], []
    for i, istat in enumerate(lijst, 1):
        t = time.time()
        print(f"[{i}/{len(lijst)}] {istat}")
        try:
            d = paspoort.paspoort(istat)
            html = paspoort_html.maak(istat)
            shutil.copy(html, WEB / f"{istat}.html")
            klaar.append(f"{istat} {d['naam']}")
            if istat not in ade:
                zonder_ade.append(f"{istat} {d['naam']}")
        except SystemExit as e:
            fout.append(f"{istat}: {e}")
        except Exception as e:  # noqa: BLE001  - één mislukte gemeente mag de rest niet tegenhouden
            fout.append(f"{istat}: {type(e).__name__}: {e}")
        finally:
            js = paspoort.PW / f"{istat}.geojsonseq"   # OSM-uitsnede (honderden MB) niet bewaren
            if js.exists():
                js.unlink()
        print(f"  {time.time() - t:.0f} s")
    print(f"\nKlaar: {len(klaar)}" + "".join(f"\n  {k}" for k in klaar))
    if zonder_ade:
        print("\nNog zonder Agenzia delle Entrate (aanvullen in config/agenzia_entrate.json en opnieuw draaien):"
              + "".join(f"\n  {k}" for k in zonder_ade))
    if fout:
        print("\nMislukt:" + "".join(f"\n  {k}" for k in fout))
    print(f"\nZet de map {WEB.relative_to(ROOT)} op de server.")


if __name__ == "__main__":
    main(sys.argv[1:])
