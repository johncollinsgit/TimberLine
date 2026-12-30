"""Share one public npm ci within this workflow. A cache key alone is never proof."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys


def public_lock(lock):
    packages = lock.get('packages', {})
    return len(packages) > 1 and all(
        (entry.get('inBundle') and not entry.get('resolved')) or
        (entry.get('resolved', '').startswith('https://registry.npmjs.org/')
         and entry.get('integrity', '').startswith('sha512-'))
        for name, entry in packages.items() if name)


def fingerprint(path):
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def runtime():
    node = subprocess.check_output(['node', '-p', 'process.platform+"-"+process.arch+"-"+process.version'],
                                   text=True).strip()
    return node + '-' + fingerprint(Path('package-lock.json'))


def run(action, archive, output):
    modules = Path('node_modules')
    if action == 'prepare':
        if not public_lock(json.loads(Path('package-lock.json').read_text(encoding='utf-8'))):
            return
        for _, _, files in os.walk(modules):
            if {'.npmrc', '.env', 'auth.json'}.intersection(files):
                return
        limit = os.environ.get('CI_NODE_PACK_SECONDS')
        try:
            subprocess.run(['tar', '-cf', str(archive), 'node_modules'], check=True,
                           timeout=int(limit) if limit else None)
        except subprocess.TimeoutExpired:
            print('Packing exceeded the time budget. Workers will install from the lockfile.')
            return
        print('digest=' + fingerprint(archive), file=output)
        print('runtime=' + runtime(), file=output)
    elif action == 'restore':
        if (not archive.is_file() or archive.is_symlink() or modules.exists() or modules.is_symlink()
                or runtime() != os.environ.get('NODE_RUNTIME')
                or fingerprint(archive) != os.environ.get('NODE_DIGEST')):
            print('Cache unavailable or mismatched. Reinstalling from the lockfile.')
            return
        subprocess.run(['tar', '-xf', str(archive)], check=True)
        if not modules.is_dir():
            raise RuntimeError('Missing npm install')
        print('verified=true', file=output)
    else:
        raise ValueError('Unknown action')


if __name__ == '__main__':
    with open(os.environ['GITHUB_OUTPUT'], 'a') as output:
        run(sys.argv[1], Path(os.environ['RUNNER_TEMP']) / 'ci-node.tar', output)
