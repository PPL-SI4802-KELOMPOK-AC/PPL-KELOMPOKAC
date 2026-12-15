"""Run the project's bundled Trivy 0.77.0 for Windows x64."""
import hashlib
import shutil
import subprocess
import sys
from pathlib import Path
from tempfile import TemporaryDirectory
from zipfile import ZipFile

ROOT = Path(__file__).resolve().parent
EXE = ROOT / "trivy.exe"
SHA256 = "74620b113b62939febd6c6665a211edec41ad9692d5685ec19c474eef3c161a6"


def verify(path):
    digest = hashlib.sha256()
    with path.open("rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            digest.update(chunk)
    if digest.hexdigest() != SHA256:
        sys.exit(f"SHA-256 tidak cocok untuk {path}. Periksa versi dan integritas Trivy.")


def main():
    if sys.platform != "win32":
        sys.exit("Paket ini untuk Windows x64. Di sistem lain gunakan trivy fs --timeout 30m .")
    if EXE.exists():
        verify(EXE)
    else:
        with TemporaryDirectory(dir=ROOT) as temp:
            candidate = Path(temp) / EXE.name
            with ZipFile(ROOT / "trivy-windows-x64.zip") as archive:
                with archive.open(EXE.name) as source, candidate.open("wb") as target:
                    shutil.copyfileobj(source, target)
            verify(candidate)
            candidate.rename(EXE)
    return subprocess.call([str(EXE), *sys.argv[1:]])


if __name__ == "__main__":
    sys.exit(main())
