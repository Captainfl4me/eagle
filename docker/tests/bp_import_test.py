import importlib
import sys
from pathlib import Path
from types import ModuleType

modules = ModuleType('woob_modules')
modules.__path__ = [str(Path(sys.argv[1]).resolve())]
sys.modules['woob_modules'] = modules

importlib.import_module('woob_modules.bp.browser')
importlib.import_module('woob_modules.linebourse.browser')
