"""Sube el código de Electron. No toca la base, la URL ni los archivos del servidor."""

import os
import sys
from ftplib import FTP, error_perm
from pathlib import Path

RAIZ = Path("electron")
REMOTO = "/public_html"

# Configuración de cada máquina. El servidor conserva la suya.
EXCLUIR = {
    "system/application/config/database.php",
    "system/application/config/config.php",
    "system/application/config/correo_ses.php",
    "system/application/config/ip_local.php",
    "php.ini",
    "router.php",
    "error_log",
    "index.php-",
}

PREFIJOS = (
    "tmp/",
    "system/repository/",
    "system/logs/",
    "system/cache/",
)


def incluir(relativo: str) -> bool:
    if relativo in EXCLUIR or relativo.endswith("_respaldo.php"):
        return False
    if relativo.endswith(("~", ".bak", ".orig", ".swp")):
        return False
    if any(relativo.startswith(prefijo) for prefijo in PREFIJOS):
        return False
    return True


def candidatos() -> list[Path]:
    archivos = []
    for ruta in RAIZ.rglob("*"):
        if not ruta.is_file():
            continue
        relativo = ruta.relative_to(RAIZ).as_posix()
        if incluir(relativo):
            archivos.append(ruta)
    return archivos


def asegurar(ftp: FTP, carpeta: str, creadas: set[str]) -> None:
    if carpeta in creadas or carpeta in ("", "/"):
        return
    padre = carpeta.rsplit("/", 1)[0]
    asegurar(ftp, padre, creadas)
    try:
        ftp.mkd(carpeta)
    except error_perm:
        pass
    creadas.add(carpeta)


def main() -> None:
    archivos = candidatos()
    if not archivos:
        raise SystemExit("no hay archivos para publicar")
    if os.environ.get("SOLO_LISTA") == "1":
        for ruta in archivos:
            print(ruta.relative_to(RAIZ).as_posix())
        print("total", len(archivos), file=sys.stderr)
        return

    ftp = FTP(os.environ["FTP_HOST"], timeout=60)
    ftp.login(os.environ["FTP_USER"], os.environ["FTP_PASSWORD"])
    creadas: set[str] = set()
    subidos = 0
    iguales = 0
    for ruta in archivos:
        relativo = ruta.relative_to(RAIZ).as_posix()
        destino = f"{REMOTO}/{relativo}"
        local = ruta.stat().st_size
        try:
            remoto = ftp.size(destino)
        except error_perm:
            remoto = None
        if remoto == local:
            iguales += 1
            continue
        asegurar(ftp, destino.rsplit("/", 1)[0], creadas)
        with ruta.open("rb") as handle:
            ftp.storbinary("STOR " + destino, handle)
        subidos += 1
        print("subido", relativo)
    ftp.quit()
    print("publicados", subidos, "sin cambio", iguales)


if __name__ == "__main__":
    main()
