#!/usr/bin/env python3
"""Partition PHPUnit's configured files, including legacy unnamespaced classes."""

import argparse
import os
import re
import subprocess
from pathlib import Path
import xml.etree.ElementTree as ET


def partition(root, total):
    if total < 1:
        raise ValueError('Shard count must be positive')
    tree = ET.parse(root / 'phpunit.xml')
    suites = tree.getroot().find('testsuites')
    if suites is None:
        raise ValueError('Missing configured test suites')
    files = set()
    for suite in suites:
        if suite.tag != 'testsuite':
            raise ValueError(f'Unsupported test suite definition: {suite.tag}')
        selected = set()
        excluded = []
        for entry in suite:
            relative = (entry.text or '').strip()
            target = (root / relative).resolve()
            if not target.is_relative_to(root.resolve()):
                raise ValueError('Test paths must stay inside the checkout')
            if entry.tag == 'directory':
                if set(entry.attrib) - {'suffix', 'prefix'} or not target.is_dir():
                    raise ValueError(f'Unsupported or missing test directory: {relative}')
                suffix = entry.get('suffix', 'Test.php')
                prefix = entry.get('prefix', '')
                selected.update(path for path in target.rglob('*')
                                if path.is_file() and path.name.startswith(prefix)
                                and path.name.endswith(suffix))
            elif entry.tag == 'file' and target.is_file() and not entry.attrib:
                selected.add(target)
            elif entry.tag == 'exclude' and not entry.attrib:
                excluded.append(target)
            else:
                raise ValueError(f'Unsupported test entry: {entry.tag} {relative}')
        files.update(path for path in selected
                     if not any(path == exclude or exclude in path.parents for exclude in excluded))
    if len(files) < total:
        raise ValueError('Every shard must contain configured test files')
    costs = {}
    for path in files:
        relative = path.relative_to(root.resolve()).as_posix()
        source = path.read_bytes() if relative.startswith('tests/PosLive/') else b''
        costs[relative] = estimate_cost(path.stat().st_size, source)
    return tree, assign(costs, total)


def estimate_cost(size, source):
    # PosLiveTestCase rebuilds SQLite for each example. Across the 20-run
    # sample, give these examples a 70 KB premium, leaving each shard mixed.
    examples = len(re.findall(rb'(?m)^\s*(?:it|test)\s*\(', source)) if b'PosLiveTestCase' in source else 0
    return size + 70_000 * examples


def assign(costs, total):
    groups = [[] for _ in range(total)]
    weights = [0] * total
    for path in sorted(costs, key=lambda path: (-costs[path], path)):
        index = min(range(total), key=lambda index: (weights[index], index))
        groups[index].append(path)
        weights[index] += costs[path]
    # Start expensive files before the worker pool drains. The later stable
    # dependency/product partition still has priority and keeps all files.
    return groups


def dependent_tests(root, files, changed):
    """Reverse App class references, including consumers outside the named product.

    Dynamic resolution may be invisible here. This affects order only.
    """
    # Read tracked blobs in one pass, avoiding thousands of per-file opens.
    matches = subprocess.run(
        ['git', 'grep', '-z', '--cached', '-o', '-E', r'App(\\[A-Za-z_][A-Za-z0-9_]*)+',
         '--', 'app/*.php', 'tests/*.php', 'routes/*.php'], cwd=root, capture_output=True)
    reverse = {}
    if matches.returncode == 0:
        for row in matches.stdout.splitlines():
            path, _, reference = row.partition(b'\0')
            if reference.startswith(b'App\\'):
                dependency = 'app/' + reference.decode()[4:].replace(chr(92), '/') + '.php'
                reverse.setdefault(dependency, set()).add(os.fsdecode(path))
    # HTTP tests often reference a route instead of importing its controller.
    routes = subprocess.run(['git', 'grep', '-z', '--cached', '-E', 'Controller::class',
                             '--', 'routes/*.php'], cwd=root, capture_output=True)
    controllers = {}
    for path in reverse:
        if path.endswith('Controller.php'):
            controllers.setdefault(Path(path).stem, set()).add(path)
    endpoints = {}
    for row in routes.stdout.splitlines():
        match = re.search(rb"""Route::\w+\(['"](/[^'"{?]+)['"],\s*\[(\w+Controller)::class""", row)
        if match:
            endpoint, controller = match.groups()
            endpoints.setdefault(endpoint, set()).update(controllers.get(controller.decode(), ()))
    if endpoints:
        urls = subprocess.run(['git', 'grep', '-z', '--cached', '-o', '-E', '/[a-zA-Z0-9_/-]+',
                               '--', 'tests/*.php'], cwd=root, capture_output=True)
        for row in urls.stdout.splitlines():
            path, _, endpoint = row.partition(b'\0')
            for dependency in endpoints.get(endpoint, ()):
                reverse.setdefault(dependency, set()).add(os.fsdecode(path))
    seen = set(changed)
    pending = list(seen)
    while pending:
        for consumer in reverse.get(pending.pop(), ()):
            if consumer not in seen:
                pending.append(consumer)
                seen.add(consumer)
    return seen.intersection(files)


def prioritize(files, products, linked=()):
    # Stable partition inside the assigned shard. Never filter discovery or
    # move a test between runners, even on mixed or unrecognized changes.
    prefixes = tuple(f'tests/{suite}/{name}/' for name in products if name
                     for suite in ('Feature', 'Unit', 'Integration'))
    return sorted(files, key=lambda path: (path not in linked, not path.startswith(prefixes)))


def write_config(root, index, total, output, products=(), changed=()):
    if not 1 <= index <= total:
        raise ValueError('Shard index must be between one and the shard count')
    if output.parent.resolve() != root.resolve():
        raise ValueError('Write the shard configuration beside phpunit.xml to preserve relative paths')
    tree, groups = partition(root, total)
    suites = tree.getroot().find('testsuites')
    suites.clear()
    suite = ET.SubElement(suites, 'testsuite', {'name': f'CI shard {index}/{total}'})
    files = groups[index - 1]
    linked = dependent_tests(root, files, changed) if changed else set()
    selected = prioritize(files, products, linked)
    if changed:
        print(f'{len(linked)} changed or dependent tests first in shard {index}')
    for path in selected:
        ET.SubElement(suite, 'file').text = path
    ET.indent(tree, space='    ')
    tree.write(output, encoding='utf-8', xml_declaration=True)
    return selected


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--index', type=int, required=True)
    parser.add_argument('--total', type=int, default=6)
    args = parser.parse_args()
    changed = []
    revisions = [os.environ.get(name, '') for name in ('PR_BASE', 'PR_HEAD')]
    if all(re.fullmatch('[0-9a-f]{40}', sha) for sha in revisions):
        diff = subprocess.run(['git', 'diff', '--name-only', '-z', *revisions, '--', 'app', 'tests'],
                              capture_output=True)
        if diff.returncode == 0:
            changed = [os.fsdecode(path) for path in diff.stdout.split(b'\0') if path.endswith(b'.php')]
    selected = write_config(Path.cwd(), args.index, args.total, Path.cwd() / '.phpunit-ci.xml',
                            os.environ.get('PHP_TEST_PRIORITY', '').split(','), changed)
    print(f'Shard {args.index}/{args.total}: {len(selected)} configured test files')
