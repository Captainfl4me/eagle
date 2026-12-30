import importlib
import tempfile
from pathlib import Path
from types import SimpleNamespace

from woob.core.modules import RepositoryModulesLoader


class LocalRepository:
    local = True

    def localurl2path(self):
        return '/opt/woob-dev-modules'


with tempfile.TemporaryDirectory(prefix='woob-module-paths-') as directory:
    modules_dir = Path(directory) / 'woob_modules'
    dependent_dir = modules_dir / 'dependent'
    dependent_dir.mkdir(parents=True)
    (modules_dir / '__init__.py').write_text(
        'from pkgutil import extend_path\n__path__ = extend_path(__path__, __name__)\n'
    )
    (dependent_dir / '__init__.py').write_text(
        'from woob_modules.linebourse.browser import LinebourseAPIBrowser\n'
    )

    repositories = SimpleNamespace(
        modules_dir=str(modules_dir),
        version='3.7',
        repositories=[LocalRepository()],
    )
    RepositoryModulesLoader(repositories)

    import woob_modules

    assert '/opt/woob-dev-modules' in woob_modules.__path__, list(woob_modules.__path__)
    importlib.import_module('woob_modules.dependent')
    importlib.import_module('woob_modules.bp.browser')

print('MODULE_PATHS_OK')
