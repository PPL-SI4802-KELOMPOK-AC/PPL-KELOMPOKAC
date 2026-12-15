"""Display labels for the folder scopes discovered by corpus.py."""


def scope_info(scope):
    # The full relative path remains the unique key, even for equal folder names.
    root, _, folder = scope.partition("/")
    group = {"app": "Aplikasi", "database": "Database", "tests": "Pengujian"}.get(root, root)
    if root == "app" and folder.startswith(("Http/", "Console/")):
        folder = folder.split("/", 1)[1]
    if root == "database":
        folder = folder.capitalize()
    label = folder.replace("/", " / ") if folder else root + " (root)"
    return {"group": group, "label": label}
