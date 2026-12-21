"""Sube el código de Electron. No toca la base, la URL ni los archivos del servidor."""

import hashlib
import io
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

MANIFIESTO = REMOTO + "/.deploy-manifest.sha256"
TEXTO = {".php", ".js", ".css", ".html", ".htm", ".json", ".xml", ".txt"}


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


def resumen(ruta: Path) -> str:
    digest = hashlib.sha256()
    with ruta.open("rb") as handle:
        for bloque in iter(lambda: handle.read(1024 * 1024), b""):
            digest.update(bloque)
    return digest.hexdigest()


def leer_manifiesto(ftp: FTP) -> dict[str, str] | None:
    buffer = io.BytesIO()
    try:
        ftp.retrbinary("RETR " + MANIFIESTO, buffer.write)
    except error_perm:
        return None
    guardado: dict[str, str] = {}
    for linea in buffer.getvalue().decode("utf-8", "replace").splitlines():
        partes = linea.split("  ", 1)
        if len(partes) == 2 and len(partes[0]) == 64:
            guardado[partes[1]] = partes[0]
    return guardado


def resumen_remoto(ftp: FTP, destino: str) -> str | None:
    digest = hashlib.sha256()
    try:
        ftp.retrbinary("RETR " + destino, digest.update)
    except error_perm:
        return None
    return digest.hexdigest()


def guardar_manifiesto(ftp: FTP, actual: dict[str, str]) -> None:
    lineas = [f"{actual[nombre]}  {nombre}\n" for nombre in sorted(actual)]
    buffer = io.BytesIO("".join(lineas).encode("utf-8"))
    ftp.storbinary("STOR " + MANIFIESTO, buffer)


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
    previo = leer_manifiesto(ftp)
    creadas: set[str] = set()
    subidos = 0
    iguales = 0
    actual: dict[str, str] = {}
    for ruta in archivos:
        relativo = ruta.relative_to(RAIZ).as_posix()
        destino = f"{REMOTO}/{relativo}"
        digest = resumen(ruta)
        actual[relativo] = digest
        if previo is not None and previo.get(relativo) == digest:
            iguales += 1
            continue
        if previo is None:
            try:
                remoto = ftp.size(destino)
            except error_perm:
                remoto = None
            if remoto == ruta.stat().st_size and (
                ruta.suffix.lower() not in TEXTO or resumen_remoto(ftp, destino) == digest
            ):
                iguales += 1
                continue
        asegurar(ftp, destino.rsplit("/", 1)[0], creadas)
        with ruta.open("rb") as handle:
            ftp.storbinary("STOR " + destino, handle)
        subidos += 1
        print("subido", relativo)
    guardar_manifiesto(ftp, actual)
    ftp.quit()
    print("publicados", subidos, "sin cambio", iguales)


if __name__ == "__main__":
    main()
