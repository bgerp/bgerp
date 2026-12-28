"""Поправя българските заглавия на табовете в локалния контейнер на Euro-Office."""

import json
from pathlib import Path
import subprocess
import tempfile


ROOT = "euro-office:/var/www/euro-office/documentserver"
EDITORS = {
    "documenteditor": "DE",
    "spreadsheeteditor": "SSE",
    "presentationeditor": "PE",
    "pdfeditor": "PDFE",
}


def translate(data, prefix):
    original = json.loads(data)
    labels = original.copy()
    # Презентациите имат и втори набор от заглавия (capTab).
    for kind in ("textTab", "capTab"):
        key = f"{prefix}.Views.Toolbar.{kind}"
        if labels.get(key + "Home") == "У дома":
            labels[key + "Home"] = "Начало"
        if labels.get(key + "File") == "досие":
            labels[key + "File"] = "Файл"
    if labels == original:
        return data
    return json.dumps(labels, ensure_ascii=False, indent=2).encode("utf-8")


def update_file(path, transform, *args):
    source = f"{ROOT}/{path}"
    with tempfile.TemporaryDirectory() as directory:
        local = Path(directory) / Path(path).name
        subprocess.run(["docker", "cp", source, str(local)], check=True)
        original = local.read_bytes()
        updated = transform(original, *args)
        if updated != original:
            local.write_bytes(updated)
            subprocess.run(["docker", "cp", str(local), source], check=True)
            print(path)


def refresh_cache(worker):
    # Euro-Office пази речниците и след принудително презареждане на страницата.
    refresh = Path(__file__).with_name("bg-menu-cache.js").read_text(encoding="utf-8").encode("utf-8")
    if b"g_cacheName=" not in worker or refresh in worker:
        return worker
    return worker + b"\n" + refresh


def main():
    for editor, prefix in EDITORS.items():
        update_file(f"web-apps/apps/{editor}/main/locale/bg.json", translate, prefix)
    update_file("sdkjs/common/serviceworker/document_editor_service_worker.js", refresh_cache)


if __name__ == "__main__":
    main()
