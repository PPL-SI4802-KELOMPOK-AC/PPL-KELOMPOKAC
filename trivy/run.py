"""Run the project's bundled Trivy 0.77.0 for Windows x64."""
import hashlib
import os
import platform
import re
import shutil
import stat
import subprocess
import sys
from pathlib import Path
from tempfile import TemporaryDirectory
from zipfile import ZipFile

ROOT = Path(__file__).absolute().parent
EXE = ROOT / "trivy.exe"
SHA256 = "74620b113b62939febd6c6665a211edec41ad9692d5685ec19c474eef3c161a6"


def verify(path):
    digest = hashlib.sha256()
    with path.open("rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            digest.update(chunk)
    if digest.hexdigest() != SHA256:
        sys.exit(f"SHA-256 tidak cocok untuk {path}. Periksa versi dan integritas Trivy.")


def extract(destination):
    with ZipFile(ROOT / "trivy-windows-x64.zip") as archive:
        with archive.open(EXE.name) as source, destination.open("wb") as target:
            shutil.copyfileobj(source, target)
    verify(destination)


def is_link(info):
    return stat.S_ISLNK(info.st_mode) or bool(
        getattr(info, "st_file_attributes", 0) & stat.FILE_ATTRIBUTE_REPARSE_POINT
    )


def check_directory(path):
    info = path.lstat()
    if not stat.S_ISDIR(info.st_mode) or is_link(info) or path.resolve(strict=True) != path:
        raise ValueError(f"Direktori laporan tidak aman: {path}")


def check_report(path, required=False):
    try:
        info = path.lstat()
    except FileNotFoundError:
        if required:
            raise
        return
    if not stat.S_ISREG(info.st_mode) or is_link(info) or info.st_nlink != 1 or path.resolve(strict=True) != path:
        raise ValueError(f"File laporan tidak aman: {path}")


def report_destination(value):
    if not value:
        return None
    path = Path(value)
    if ".." in path.parts or (not path.is_absolute() and (path.drive or path.root)):
        raise ValueError("Path traversal atau path relatif drive pada output Trivy ditolak.")
    path = path if path.is_absolute() else ROOT.parent / path
    if path.parent != ROOT or not re.fullmatch(
        r"report(?:[-_.][A-Za-z0-9_-]+)*\.(?:json|txt|html|xml|csv|sarif|spdx|cdx)",
        path.name, re.IGNORECASE,
    ):
        raise ValueError("Output Trivy harus berupa file report.* atau report-<nama>.* di folder trivy/.")
    check_directory(ROOT)
    check_report(path)
    return path


def scan_arguments(arguments):
    destination = report_destination(os.environ.get("TRIVY_OUTPUT", ""))
    cleaned = []
    index = 0
    while index < len(arguments):
        arg = arguments[index]
        index += 1
        if arg in ("--output", "-o"):
            if index == len(arguments) or arguments[index].startswith("-"):
                raise ValueError("Nilai --output wajib diisi.")
            destination = report_destination(arguments[index])
            index += 1
        elif arg.startswith("--output="):
            destination = report_destination(arg.split("=", 1)[1])
        elif arg.startswith("-o") and not arg.startswith("--"):
            value = arg[2:]
            destination = report_destination(value[1:] if value.startswith("=") else value)
        elif arg == "--" or (
            arg.startswith("-") and not arg.startswith("--") and len(arg) > 2
            and arg[1] not in "fstc" and not re.fullmatch(r"-[dqv]=(true|false)", arg)
        ):
            raise ValueError("Gunakan flag panjang atau pisahkan flag pendek dan nilainya.")
        else:
            cleaned.append(arg)
    return cleaned, destination


def run(executable, arguments, destination):
    environment = os.environ.copy()
    environment.pop("TRIVY_OUTPUT", None)
    if destination is None:
        return subprocess.call([str(executable), *arguments], cwd=ROOT.parent, env=environment)

    check_directory(ROOT)
    check_report(destination)
    with TemporaryDirectory(prefix=".report-", dir=ROOT) as temp:
        temporary = Path(temp)
        staged = temporary / destination.name
        result = subprocess.call(
            [str(executable), *arguments, f"--output={staged}"], cwd=ROOT.parent, env=environment,
        )
        if result == 0:
            check_directory(ROOT)
            check_directory(temporary)
            check_report(staged, required=True)
            check_report(destination)
            staged.replace(destination)
        return result


def main():
    if sys.platform != "win32":
        sys.exit("Paket ini untuk Windows x64. Di sistem lain gunakan trivy fs --timeout 30m .")
    if platform.machine().lower() not in ("amd64", "x86_64"):
        sys.exit("Executable Trivy dalam repository memerlukan Windows x64.")
    check_directory(ROOT)
    arguments = sys.argv[1:]
    if arguments and arguments[0] in ("fs", "filesystem"):
        arguments, destination = scan_arguments(arguments)
        if destination is None:
            # Override output paths from inherited Trivy configuration as well.
            arguments.append("--output=")
    elif arguments in (["--version"], ["version"], ["--help"], ["-h"]):
        destination = None
        report_destination(os.environ.get("TRIVY_OUTPUT", ""))
    else:
        raise ValueError("Launcher ini mendukung pemindaian filesystem (fs), --version, dan --help.")
    if EXE.exists():
        try:
            verify(EXE)
        except PermissionError:
            # An executable extracted by a different Windows account may be unreadable.
            # Preserve it and use the same verified archive for this invocation.
            print("Trivy lokal tidak dapat dibaca. Menggunakan salinan sementara dari arsip tim.", file=sys.stderr)
            with TemporaryDirectory(prefix="terangdesa-trivy-") as temp:
                candidate = Path(temp) / EXE.name
                extract(candidate)
                return run(candidate, arguments, destination)
    else:
        with TemporaryDirectory(dir=ROOT) as temp:
            candidate = Path(temp) / EXE.name
            extract(candidate)
            candidate.rename(EXE)
    return run(EXE, arguments, destination)


if __name__ == "__main__":
    try:
        sys.exit(main())
    except (OSError, ValueError) as error:
        sys.exit(f"Trivy tidak dapat dijalankan: {error}")
