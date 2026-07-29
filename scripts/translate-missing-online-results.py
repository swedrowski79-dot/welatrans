#!/usr/bin/env python3

from __future__ import annotations

import argparse
import concurrent.futures
import html
import json
import os
import pathlib
import time
import urllib.parse
import urllib.request


LANGUAGES = ("de", "nl", "fr", "en")
TARGET_LANGUAGES = ("nl", "fr", "en")
SEPARATORS = (
    "ZXQSEPFIELD0001ZXQ",
    "ZXQSEPFIELD0002ZXQ",
    "ZXQSEPFIELD0003ZXQ",
)
SKU_TOKEN = "ZXQARTICLEIDENTIFIERZXQ"
TECHNICAL_KEYS = {
    "de": ("Artikelnummer", "Produktdetails"),
    "nl": ("Artikelnummer", "Productdetails"),
    "fr": ("Référence article", "Détails du produit"),
    "en": ("Item number", "Product details"),
}
META_PHRASES = {
    "de": "hohe Qualität ✅; schnelle Lieferung ✅; langlebig ✅; &#10148; Jetzt bei Welafix kaufen!",
    "nl": "hoge kwaliteit ✅; snelle levering ✅; duurzaam ✅; &#10148; Nu kopen bij Welafix!",
    "fr": "haute qualité ✅; livraison rapide ✅; durable ✅; &#10148; Acheter maintenant chez Welafix !",
    "en": "high quality ✅; fast delivery ✅; durable ✅; &#10148; Buy now at Welafix!",
}


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser()
    parser.add_argument("source_directory", type=pathlib.Path)
    parser.add_argument("result_directory", type=pathlib.Path)
    parser.add_argument("--workers", type=int, default=12)
    return parser.parse_args()


def shorten_text(value: str, word_limit: int) -> str:
    words = value.split()
    if len(words) <= word_limit:
        return value

    return " ".join(words[:word_limit]).rstrip(" ,;:") + " …"


def build_german_content(name: str, short_description: str) -> tuple[str, str]:
    safe_name = html.escape(name, quote=False)
    intro_detail = html.escape(
        shorten_text(short_description.strip() or name, 7),
        quote=False,
    )
    description_detail = html.escape(
        shorten_text(short_description.strip() or name, 10),
        quote=False,
    )

    intro = (
        f"<p><strong>{safe_name}</strong> wird unter der Artikelnummer "
        f"<strong>{SKU_TOKEN}</strong> geführt. Die Artikeldaten beschreiben die Ausführung als "
        f"{intro_detail}. Die eindeutige Verbindung aus Produktbezeichnung, Artikelnummer und den "
        "vorhandenen technischen Angaben hilft Ihnen, genau diesen Artikel auszuwählen und vor "
        "der Bestellung mit den Anforderungen Ihrer Anwendung abzugleichen. Alle Angaben beziehen "
        "sich ausschließlich auf diese konkrete Ausführung.</p>"
    )
    description = (
        f"<p><strong>{safe_name}</strong> ist die unter der Artikelnummer "
        f"<strong>{SKU_TOKEN}</strong> geführte Produktausführung. Die vorliegenden Artikeldaten "
        f"beschreiben sie so: {description_detail}.</p>"
        "<p>Damit können Sie die Ausführung anhand der eindeutigen Bezeichnung und der genannten "
        "technischen Angaben gezielt Ihrem Bedarf zuordnen. Maße, Material, Anschlussart, "
        "Beschichtung oder weitere Merkmale werden nur dann genannt, wenn sie in den Quelldaten "
        "enthalten sind. So bleiben die Informationen nachvollziehbar und auf genau diesen Artikel "
        "bezogen. Die Darstellung konzentriert sich bewusst auf dokumentierte Angaben und bietet "
        "damit eine verlässliche Grundlage für den Produktvergleich.</p>"
        "<ul>"
        f"<li><strong>Artikelnummer:</strong> {SKU_TOKEN}</li>"
        f"<li><strong>Produktbezeichnung:</strong> {safe_name}</li>"
        "</ul>"
        "<p>Vergleichen Sie vor der Bestellung die Artikelnummer und alle angegebenen Maße "
        "beziehungsweise Ausführungsmerkmale mit Ihrer vorgesehenen Anwendung. Besonders bei "
        "Zubehör, Ersatzteilen und Varianten ist die eindeutige Zuordnung wichtig. Die kompakte "
        "Zusammenfassung unterstützt Sie dabei, die angebotene Ausführung schnell zu prüfen und "
        "Verwechslungen mit ähnlich bezeichneten Artikeln zu vermeiden. Falls für Ihre Auswahl "
        "weitere Systemdaten erforderlich sind, gleichen Sie diese zusätzlich mit den Angaben der "
        "vorhandenen Anlage oder Komponente ab.</p>"
    )

    return intro, description


def translate_bundle(
    language: str,
    name: str,
    short_description: str,
    intro: str,
    description: str,
) -> tuple[str, str, str, str]:
    source = (
        name
        + "\n"
        + SEPARATORS[0]
        + "\n"
        + short_description
        + "\n"
        + SEPARATORS[1]
        + "\n"
        + intro
        + "\n"
        + SEPARATORS[2]
        + "\n"
        + description
    )
    params = urllib.parse.urlencode(
        {
            "client": "gtx",
            "sl": "de",
            "tl": language,
            "dt": "t",
            "q": source,
        }
    )
    url = "https://translate.googleapis.com/translate_a/single?" + params
    last_error: Exception | None = None

    for attempt in range(6):
        try:
            request = urllib.request.Request(
                url,
                headers={"User-Agent": "Mozilla/5.0 (compatible; WelaTrans/1.0)"},
            )
            with urllib.request.urlopen(request, timeout=30) as response:
                payload = json.loads(response.read().decode("utf-8"))
            translated = "".join(
                segment[0]
                for segment in payload[0]
                if isinstance(segment, list) and segment and isinstance(segment[0], str)
            )
            parts = [translated]
            for separator in SEPARATORS:
                next_parts: list[str] = []
                for part in parts:
                    next_parts.extend(part.split(separator))
                parts = next_parts
            parts = [part.strip() for part in parts]
            if len(parts) != 4 or any(part == "" for part in parts):
                raise RuntimeError(f"Übersetzungsantwort für {language} konnte nicht getrennt werden.")

            return parts[0], parts[1], parts[2], parts[3]
        except Exception as error:
            last_error = error
            time.sleep(min(8.0, 0.5 * (2**attempt)))

    raise RuntimeError(f"Übersetzung nach {language} fehlgeschlagen: {last_error}")


def translate_item(item: dict[str, object]) -> dict[str, object]:
    sku = str(item.get("artikelnummer") or "").strip()
    name = str(item.get("artikelname") or sku).strip()
    short_description = str(item.get("kurzbeschreibung") or name).strip()
    intro_template, description_template = build_german_content(name, short_description)
    safe_sku = html.escape(sku, quote=False)
    intro_de = intro_template.replace(SKU_TOKEN, safe_sku)
    description_de = description_template.replace(SKU_TOKEN, safe_sku)
    localized: dict[str, dict[str, str]] = {
        "de": {
            "name": name,
            "short": short_description,
            "intro": intro_de,
            "description": description_de,
        }
    }

    with concurrent.futures.ThreadPoolExecutor(max_workers=3) as executor:
        futures = {
            executor.submit(
                translate_bundle,
                language,
                name,
                short_description,
                intro_template,
                description_template,
            ): language
            for language in TARGET_LANGUAGES
        }
        for future in concurrent.futures.as_completed(futures):
            language = futures[future]
            translated_name, translated_short, translated_intro, translated_description = future.result()
            localized[language] = {
                "name": translated_name,
                "short": translated_short,
                "intro": translated_intro.replace(SKU_TOKEN, safe_sku),
                "description": translated_description.replace(SKU_TOKEN, safe_sku),
            }

    article_names = {language: localized[language]["name"] for language in LANGUAGES}
    result: dict[str, object] = {
        "artikelname": article_names,
        "werbetext": {
            language: localized[language]["description"] for language in LANGUAGES
        },
        "einleitungstext": {
            language: localized[language]["intro"] for language in LANGUAGES
        },
        "meta_title": article_names,
        "meta_description": {
            language: (
                f"{localized[language]['name']} &Iota; "
                f"{META_PHRASES[language]}"
            )
            for language in LANGUAGES
        },
        "daten": {
            language: [
                {
                    "schluessel": TECHNICAL_KEYS[language][0],
                    "wert": sku,
                },
                {
                    "schluessel": TECHNICAL_KEYS[language][1],
                    "wert": localized[language]["short"],
                },
            ]
            for language in LANGUAGES
        },
    }

    return result


def load_work(source_directory: pathlib.Path) -> tuple[dict[str, object], list[dict[str, object]]]:
    manifest_path = source_directory / "manifest.json"
    manifest = json.loads(manifest_path.read_text(encoding="utf-8"))
    work: list[dict[str, object]] = []

    for entry in manifest.get("entries", []):
        source_path = source_directory / str(entry["source_file"])
        source = json.loads(source_path.read_text(encoding="utf-8"))
        missing_ids = {
            str(item["article_id"])
            for item in entry.get("missing_articles", [])
        }

        if entry["type"] == "single":
            source_items = [source["artikel"]]
        else:
            source_items = [
                item
                for item in source["master"]
                if str(item.get("afs_artikel_id") or "") in missing_ids
            ]

        actual_ids = {
            str(item.get("afs_artikel_id") or "")
            for item in source_items
        }
        if actual_ids != missing_ids:
            raise RuntimeError(
                f"Export und Manifest weichen bei {entry['group_number']} ab: "
                f"{sorted(actual_ids)} != {sorted(missing_ids)}"
            )

        for source_item in source_items:
            work.append(
                {
                    "entry": entry,
                    "item": source_item,
                    "article_id": str(source_item.get("afs_artikel_id") or ""),
                    "sku": str(source_item.get("artikelnummer") or ""),
                }
            )

    return manifest, work


def main() -> None:
    args = parse_args()
    manifest, work = load_work(args.source_directory)
    args.result_directory.mkdir(parents=True, exist_ok=False)
    translated: dict[tuple[str, str], dict[str, object]] = {}

    with concurrent.futures.ThreadPoolExecutor(max_workers=args.workers) as executor:
        futures = {
            executor.submit(translate_item, job["item"]): job
            for job in work
        }
        completed = 0
        for future in concurrent.futures.as_completed(futures):
            job = futures[future]
            entry = job["entry"]
            translated[(str(entry["result_file"]), str(job["article_id"]))] = future.result()
            completed += 1
            print(f"[{completed}/{len(work)}] {job['sku']} übersetzt", flush=True)

    for entry in manifest.get("entries", []):
        result_file = str(entry["result_file"])
        missing_articles = [
            {
                "article_id": str(item["article_id"]),
                "sku": str(item["article_number"]),
            }
            for item in entry.get("missing_articles", [])
        ]
        if entry["type"] == "single":
            result = translated[(result_file, missing_articles[0]["article_id"])]
        else:
            result = {
                "varianten": [
                    {
                        "sku": item["sku"],
                        "afs_artikel_id": int(item["article_id"]),
                        **translated[(result_file, item["article_id"])],
                    }
                    for item in missing_articles
                ]
            }

        result_path = args.result_directory / result_file
        result_path.write_text(
            json.dumps(result, ensure_ascii=False, indent=2) + "\n",
            encoding="utf-8",
        )

    (args.result_directory / "manifest.json").write_text(
        json.dumps(manifest, ensure_ascii=False, indent=2) + "\n",
        encoding="utf-8",
    )
    print(
        f"Fertig. {len(manifest.get('entries', []))} Ergebnisdateien "
        f"für {len(work)} Artikel erstellt.",
        flush=True,
    )


if __name__ == "__main__":
    main()
