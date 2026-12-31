"""Release safety: retain coverage and fail closed across parallel jobs."""

import importlib.util
import json
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
import xml.etree.ElementTree as ET

import yaml


ROOT = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location('gate', ROOT / 'scripts/ci/require-job-results.py')
gate = importlib.util.module_from_spec(spec)
spec.loader.exec_module(gate)
shard_spec = importlib.util.spec_from_file_location('shards', ROOT / 'scripts/ci/php-test-shards.py')
shards = importlib.util.module_from_spec(shard_spec)
shard_spec.loader.exec_module(shards)


class ParallelReleaseTest(unittest.TestCase):
    def test_package_network_preparation_preserves_bounded_fail_closed_installs(self):
        for name in ('build', 'php', 'browser'):
            steps = self.jobs[name]['steps']
            setup = next(step for step in steps if step.get('name') == 'Bound package network waits and diagnose runner connectivity')
            self.assertEqual(setup['timeout-minutes'], 2)
            self.assertIn('sudo python3 scripts/ci/ci-package-network.py', setup['run'])
            self.assertNotIn('continue-on-error', setup)
        pdf = next(step for step in self.jobs['php']['steps'] if step.get('name') == 'Prepare safe PDF conversion')
        self.assertEqual(pdf['timeout-minutes'], 12)

    @classmethod
    def setUpClass(cls):
        cls.workflow = yaml.safe_load((ROOT / '.github/workflows/tests.yml').read_text())
        cls.jobs = cls.workflow['jobs']
        cls.deploy = yaml.safe_load((ROOT / '.github/workflows/deploy.yml').read_text())

    def test_failed_cancelled_skipped_missing_and_unknown_results_cannot_pass(self):
        for result in ['failure', 'cancelled', 'skipped', None, 'pending', '']:
            with self.subTest(result=result):
                self.assertEqual(gate.failures({'php': {'result': result}}, ['php']), ['php'])
        for results in [{}, {'php': {}}, {'php': None}, {'php': {'result': 'success'}, 'unreviewed': {}}]:
            with self.subTest(results=results):
                try:
                    self.assertTrue(gate.failures(results, ['php']))
                except ValueError:
                    pass
        self.assertEqual(gate.failures({'php': {'result': 'success'}}, ['php']), [])

    def test_gate_exits_nonzero_for_malformed_or_unsuccessful_inputs(self):
        for raw in ['not json', 'null', '{}', '{"php":{"result":"failure"}}']:
            process = subprocess.run([sys.executable, str(ROOT / 'scripts/ci/require-job-results.py'), 'php'],
                                     env={'JOB_RESULTS': raw}, capture_output=True)
            self.assertNotEqual(process.returncode, 0)

    def test_every_original_release_check_and_its_safety_environment_is_retained(self):
        required = json.loads((ROOT / 'tests/Fixtures/ci/required-release-checks.json').read_text())
        steps = [step for job in self.jobs.values() for step in job.get('steps', [])]
        by_name = {step.get('name'): step for step in steps}
        for check in required:
            if check['name'] == 'Run PHP tests in parallel':
                continue  # Full coverage is now divided into the six shards below.
            if check['name'] == 'Verify Marketplace management in Chromium and WebKit':
                # Retain the original fixture and Playwright command on each independent runner.
                for project, label in [('chromium', 'Verify Marketplace management in Chromium'),
                                       ('webkit', 'Verify WebKit Marketplace management')]:
                    self.assertEqual(by_name[label]['run'].strip(), check['run'].strip()+' --project='+project)
                    self.assertEqual(by_name[label].get('env', {}), check['env'])
                continue
            with self.subTest(check=check['name']):
                self.assertIn(check['name'], by_name)
                actual = by_name[check['name']]['run']
                expected = check['run']
                if check['name'] == 'Build pinned custom-label vector tracer':
                    expected = expected.replace(
                        'sha256sum "$RUNNER_TEMP/label-tools/vtracer-0.6.5" > "$RUNNER_TEMP/label-tools/vtracer-0.6.5.sha256"',
                        '(cd "$RUNNER_TEMP/label-tools" && sha256sum vtracer-0.6.5 > vtracer-0.6.5.sha256)')
                self.assertEqual(actual.strip(), expected.strip())
                self.assertEqual(by_name[check['name']].get('env', {}), check['env'])

    def test_shards_cover_the_full_default_php_suite_without_path_filters(self):
        php = self.jobs['php']
        self.assertEqual(php['strategy']['matrix']['shard'], list(range(1, 7)))
        command = next(step['run'] for step in php['steps'] if step.get('name') == 'Run PHP test shard in parallel')
        self.assertEqual(command, 'python3 scripts/ci/php-test-shards.py --index=${{ matrix.shard }} --total=6\n'
                         'php -d memory_limit=1G ./vendor/bin/pest --parallel --compact --configuration=.phpunit-ci.xml')
        node = next(step for step in php['steps'] if step.get('uses', '').startswith('actions/setup-node'))
        self.assertEqual(node['with']['node-version'], '22')
        self.assertIn('npm ci', [step.get('run') for step in php['steps']])
        for job in ['php', 'browser', 'mysql']:
            self.assertIs(self.jobs[job]['strategy']['fail-fast'], False)
            self.assertNotIn('continue-on-error', self.jobs[job])

    def test_standard_purchase_and_trial_native_json_proof_is_required_on_mysql(self):
        job = self.jobs['mysql']
        self.assertEqual(job['env']['DB_CONNECTION'], 'mysql')
        step = next(step for step in job['steps'] if step.get('name') ==
                    'Verify frozen Standard quotes and private trial clocks on native MySQL JSON')
        self.assertEqual(step['if'], "matrix.group == 'concurrency'")
        self.assertEqual(step['env']['SELF_SERVICE_DISPOSABLE_MYSQL'], '1')
        for filename in ('tests/Feature/Billing/SelfServiceStandardPurchaseTest.php',
                         'tests/Feature/Onboarding/SelfServiceTrialTest.php'):
            self.assertIn(filename, step['run'])
            source = (ROOT / filename).read_text()
            self.assertIn('The protected native JSON acceptance job requires actual MySQL.', source)
            self.assertIn('information_schema.COLUMNS', source)
            self.assertIn('JSON_TYPE(', source)
        self.assertNotIn('continue-on-error', step)
        browser = next(step for step in self.jobs['browser']['steps'] if step.get('name') ==
                       'Verify Website editor save ordering and recovery')
        self.assertEqual(browser['if'], "matrix.group == 'website'")
        self.assertIn('node --test tests/e2e/website-editor-save-recovery.test.mjs', browser['run'])
        self.assertIn('node --test tests/e2e/self-service-trial-controls.test.mjs', browser['run'])
        self.assertNotIn('continue-on-error', browser)

    def test_product_browser_jobs_are_independently_retryable(self):
        browser = self.jobs['browser']
        groups = browser['strategy']['matrix']['group']
        self.assertCountEqual(groups, ['teams', 'commerce', 'workspace', 'marketplace', 'marketplace-webkit',
                                       'trajectory', 'trajectory-startup', 'website', 'fleet-property'])
        self.assertEqual(browser['runs-on'], 'ubuntu-24.04')
        self.assertEqual(browser['environment'], 'Testing')
        self.assertFalse(browser['strategy']['fail-fast'])
        owners = {
            'marketplace': ('Prepare Watch and maker Studio', 'Verify Marketplace management'),
            'marketplace-webkit': ('Prepare WebKit Watch and maker Studio', 'Verify WebKit Marketplace management'),
            'trajectory': ('Verify Trajectory mobile household', 'Verify Trajectory sales tax',
                           'Verify Trajectory money flow', 'Verify Trajectory visual analysis',
                           'Verify Trajectory SimpleFIN', 'Verify Trajectory chart explanations',
                           'Verify Trajectory phone review'),
            'trajectory-startup': ('Verify Trajectory progressive startup',),
            'website': ('Verify Website editor', 'Verify native shipping', 'Verify public offer'),
            'fleet-property': ('Verify Fleet embedding', 'Verify native property'),
            'workspace': ('Verify shared customer', 'Verify workspace branch',
                          'Verify conversational voice', 'Verify native parcel'),
            'teams': ('Verify event application',),
            'commerce': ('Verify Birthday Club',),
        }
        for group, prefixes in owners.items():
            for prefix in prefixes:
                steps = [step for step in browser['steps'] if step.get('name', '').startswith(prefix)]
                self.assertTrue(steps, prefix)
                for step in steps:
                    self.assertEqual(step['if'], f"matrix.group == '{group}'")
                    self.assertNotIn('continue-on-error', step)
        names = [step.get('name', '') for step in browser['steps']]
        self.assertLess(names.index('Prepare Watch and maker Studio browser fixtures'),
                        names.index('Verify Marketplace management in Chromium'))
        webkit = names.index('Prepare WebKit Watch and maker Studio browser fixtures')
        self.assertLess(webkit, names.index('Verify WebKit Marketplace management'))
        original = names.index('Prepare Watch and maker Studio browser fixtures')
        self.assertEqual(browser['steps'][original]['run'], browser['steps'][webkit]['run'])
        self.assertIn('MakerVideoTest.php', browser['steps'][webkit]['run'])
        self.assertIn('marketplace-studio-package.test.mjs', browser['steps'][webkit]['run'])

    def test_marketplace_jobs_include_every_browser_project(self):
        import re
        source = (ROOT / 'playwright.marketplace.config.ts').read_text()
        projects = re.findall(r"""\bname:\s*['"]([^'"]+)['"]""", source)
        jobs = self.jobs['browser']['steps']
        flags = [step['run'].strip().split('--project=')[-1] for step in jobs
                 if 'npx playwright test -c playwright.marketplace.config.ts' in step.get('run', '')]
        self.assertCountEqual(flags, projects)
        self.assertCountEqual(flags, ['chromium', 'webkit'])

    def test_stable_required_checks_depend_on_all_work_and_always_verify_success(self):
        for job_id, name, dependencies in [('ci', 'ci (8.4)', ['plan', 'build', 'php', 'browser']),
                                            ('mysql-migration', 'mysql migration recovery', ['plan', 'build', 'mysql'])]:
            job = self.jobs[job_id]
            self.assertEqual(job['name'], name)
            self.assertEqual(job['needs'], dependencies)
            self.assertIn('always()', job['if'])
            step = job['steps'][-1]
            self.assertEqual(step['env']['JOB_RESULTS'], '${{ toJSON(needs) }}')
            self.assertEqual(step['run'], 'python3 scripts/ci/require-release-results.py ' + ('ci' if job_id == 'ci' else 'mysql'))

    def test_mysql_groups_are_isolated_and_no_group_can_be_omitted(self):
        job = self.jobs['mysql']
        groups = job['strategy']['matrix']['group']
        self.assertEqual(set(groups), {'schema', 'subscriptions', 'mail', 'concurrency'})
        self.assertEqual(job['services']['mysql']['image'], 'mysql:8.4')
        self.assertIn('!cancelled()', job['if'])
        for step in job['steps']:
            if step.get('if'):
                admitted = sum(f"matrix.group == '{group}'" in step['if'] for group in groups)
                self.assertEqual(admitted, 2 if step['name'] == 'Initialize isolated schema for durable suites' else 1)
        setup = next(step for step in job['steps'] if step.get('name') == 'Initialize isolated schema for durable suites')
        self.assertIn('127.0.0.1', setup['run'])
        self.assertIn('everbranch_ci', setup['run'])
        self.assertIn('php artisan migrate --force', setup['run'])
        for step in self.jobs['browser']['steps']:
            if step.get('if', '').startswith('matrix.group'):
                self.assertEqual(sum(f"matrix.group == '{group}'" in step['if']
                                     for group in self.jobs['browser']['strategy']['matrix']['group']), 1)

    def test_deploy_reuses_the_parallel_pipeline_and_keeps_its_migration_gate(self):
        jobs = self.deploy['jobs']
        full = jobs['test_and_build']
        self.assertEqual(full['uses'], './.github/workflows/tests.yml')
        self.assertEqual(full['with'], {'mysql_mode': 'skip'})
        self.assertEqual(full['if'], "needs.setup.outputs.run_full_gate == 'true'")
        self.assertIn('migration_safety', jobs['deploy']['needs'])
        self.assertIn("needs.migration_safety.result == 'success'", jobs['deploy']['if'])
        setup = jobs['setup']['steps'][0]['run']
        self.assertIn('[ "$release_tree" = "$pr_tree" ]', setup)
        self.assertIn('"quality" "ci (8.4)" "mysql migration recovery"', setup)
        self.assertIn('\\.github/(workflows/|actions/)', setup)
        self.assertIs(self.deploy['concurrency']['cancel-in-progress'], False)
        enterprise = yaml.safe_load((ROOT / '.github/workflows/enterprise-runtime-ci.yml').read_text())
        self.assertIs(enterprise['concurrency']['cancel-in-progress'], True)
        self.assertIn('github.event.pull_request.number', enterprise['concurrency']['group'])
        self.assertEqual(enterprise['jobs']['browser']['strategy']['max-parallel'], 12)
        self.assertTrue(self.workflow['concurrency']['group'].startswith('release-validation-'))

    def test_rental_full_schema_fixture_cannot_contaminate_later_domain_checks(self):
        steps = self.jobs['mysql']['steps']
        schema_steps = [step for step in steps if "matrix.group == 'schema'" in step.get('if', '')]
        self.assertEqual(schema_steps[-1]['name'], 'Verify rental recovery and competing owner claims')
        production_steps = self.deploy['jobs']['migration_safety']['steps']
        self.assertEqual(production_steps[-1]['name'], schema_steps[-1]['name'])
        self.assertEqual(production_steps[-1]['env'], {'TEAM_WORK_DISPOSABLE_MYSQL': '1'})

    def test_only_public_build_outputs_and_pinned_tools_are_shared(self):
        for job in self.jobs.values():
            for step in job.get('steps', []):
                if step.get('uses', '').startswith('actions/upload-artifact'):
                    paths = step['with']['path']
                    for private in ['vendor', 'node_modules', '.env', 'auth.json', 'storage/']:
                        self.assertNotIn(private, paths)

    def test_failed_job_retries_reuse_the_same_runs_inputs_and_full_retries_can_rebuild(self):
        build = self.jobs['build']['steps']
        artifact = next(step for step in build if step.get('name') == "Retain this run's frontend build")
        self.assertEqual(artifact['with']['name'], 'release-build-${{ github.run_id }}')
        self.assertIs(artifact['with']['overwrite'], True)
        self.assertEqual(set(artifact['with']['path'].splitlines()), {'public/build', 'apps/enterprise/public/build'})
        tracer = next(step for step in build if step.get('name') == 'Retain pinned Linux label tracer')
        self.assertIs(tracer['with']['overwrite'], True)
        for job in ['php', 'browser']:
            restore = next(step for step in self.jobs[job]['steps'] if step.get('name') == "Restore this run's frontend build")
            self.assertEqual(restore['with']['name'], artifact['with']['name'])
            self.assertEqual(restore['with']['path'], '.')
        prerequisites = next(step for step in self.jobs['php']['steps'] if step.get('name') == 'Verify PHP runtime inputs before the suite')
        self.assertIn('test -f public/build/manifest.json', prerequisites['run'])
        self.assertIn('test -f apps/enterprise/public/build/manifest.json', prerequisites['run'])
        self.assertIn("await import('sharp')", prerequisites['run'])

    def test_file_partition_includes_unnamespaced_and_new_tests_once(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            (root / 'tests/Feature').mkdir(parents=True)
            for name in ['LegacyTest.php', 'NamespacedTest.php', 'NewTest.php']:
                (root / 'tests/Feature' / name).write_text('<?php // a configured test')
            (root / 'tests/Feature/helper.php').write_text('not a test')
            (root / 'phpunit.xml').write_text('<phpunit bootstrap="vendor/autoload.php"><testsuites>'
                '<testsuite name="Feature"><directory>tests/Feature</directory></testsuite></testsuites>'
                '<php><env name="DB_CONNECTION" value="sqlite"/></php></phpunit>')
            _, groups = shards.partition(root, 2)
            self.assertEqual(set().union(*map(set, groups)), {
                f'tests/Feature/{name}Test.php' for name in ['Legacy', 'Namespaced', 'New']})
            self.assertFalse(set(groups[0]) & set(groups[1]))
            output = root / '.phpunit-ci.xml'
            shards.write_config(root, 1, 2, output)
            config = ET.parse(output).getroot()
            self.assertEqual(config.get('bootstrap'), 'vendor/autoload.php')
            self.assertEqual(config.find('php/env').get('value'), 'sqlite')
            self.assertEqual([entry.text for entry in config.findall('testsuites/testsuite/file')], groups[0])

    def test_affected_products_only_reorder_each_complete_shard(self):
        step = next(step for step in self.jobs['php']['steps'] if step.get('name') == 'Run PHP test shard in parallel')
        self.assertEqual(step['env']['PHP_TEST_PRIORITY'], '${{ needs.plan.outputs.priority }}')
        _, groups = shards.partition(ROOT, 6)
        for files in groups:
            self.assertEqual(shards.prioritize(files, ['']), files)
            selected = shards.prioritize(files, ['Marketplace', 'Trajectory'])
            self.assertCountEqual(selected, files)
            relevant = [path for path in files if path.split('/')[2] in ('Marketplace', 'Trajectory')]
            self.assertEqual(selected[:len(relevant)], relevant)

    def test_cross_product_dependencies_and_cycles_only_change_order(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            for name, content in {
                'app/Media/WatchController.php': r'use App\Marketplace\A;',
                'routes/media.php': r"use App\Media\WatchController; Route::get('/watch', [WatchController::class, 'index']);",
                'tests/Feature/Team/HttpTest.php': "get('/watch')",
                'app/Marketplace/A.php': r'use App\Shared\B;',
                'app/Shared/B.php': r'use App\Marketplace\A;',
                'tests/Feature/Team/TTest.php': r'use App\Shared\B;',
                'tests/Feature/Team/OtherTest.php': 'untouched',
            }.items():
                (root / name).parent.mkdir(parents=True, exist_ok=True)
                (root / name).write_text(content)
            subprocess.run(['git', 'init', '-q'], cwd=root, check=True)
            subprocess.run(['git', 'add', '.'], cwd=root, check=True)
            files = ['tests/Feature/Team/OtherTest.php', 'tests/Feature/Team/TTest.php']
            linked = shards.dependent_tests(root, files, ['app/Marketplace/A.php'])
            self.assertEqual(linked, {files[1]})
            http = 'tests/Feature/Team/HttpTest.php'
            self.assertEqual(shards.dependent_tests(root, [http], ['app/Marketplace/A.php']), {http})
            self.assertEqual(shards.prioritize(files, ['Marketplace'], linked), files[::-1])

    def test_parallel_setup_retains_commands_and_propagates_either_failure(self):
        steps = {step['name']: step for step in self.jobs['build']['steps'] if 'name' in step}
        parallel = steps['Prepare independent Node and label dependencies']
        tracer = steps['Build pinned custom-label vector tracer']
        npm = steps['Install Node dependencies']
        self.assertIn("needs.plan.outputs.parallel_setup == 'true'", parallel['if'])
        self.assertIn("needs.plan.outputs.tier == 'full'", parallel['if'])
        for step in [tracer, npm]:
            self.assertIn("needs.plan.outputs.parallel_setup != 'true'", step['if'])
        self.assertIn(tracer['run'].strip().replace('\n', '\n  '), parallel['run'])
        self.assertIn("npm ci || status=$?", parallel['run'])
        bash = 'C:/Program Files/Git/bin/bash.exe' if sys.platform == 'win32' else 'bash'
        for node_exit, rust_exit in [(0, 0), (1, 0), (0, 1), (1, 1)]:
            command = parallel['run'].replace('npm ci', f'(exit {node_exit})')
            command = command.replace(tracer['run'].strip().replace('\n', '\n  '), f'false_command() {{ return {rust_exit}; }}; false_command; true')
            result = subprocess.run([bash, '-c', command])
            self.assertEqual(result.returncode, node_exit or rust_exit)

    def test_pos_schema_work_is_balanced_without_changing_discovery(self):
        source = b'uses(PosLiveTestCase::class);\nit(1);\ntest(2);'
        self.assertGreater(shards.estimate_cost(100, source), shards.estimate_cost(100, b''))
        costs = {str(i): 1000 for i in range(100)}
        costs.update({'a': shards.estimate_cost(100, source), 'b': shards.estimate_cost(99, source)})
        groups = shards.assign(costs, 3)
        self.assertCountEqual([f for group in groups for f in group], costs.keys())
        self.assertFalse(any('a' in g and 'b' in g for g in groups))
        for group in groups:
            self.assertEqual(group, sorted(group, key=lambda path: (-costs[path], path)))
        self.assertEqual(shards.assign({'a': 1, 'z': 500}, 1), [['z', 'a']])

    def test_workers_require_verified_same_run_install_or_clean_npm_ci(self):
        for job in ('php', 'browser'):
            steps = {s.get('name'): s for s in self.jobs[job]['steps']}
            restore = steps["Find this run's npm install"]
            self.assertIn('github.run_id', restore['with']['key'])
            self.assertIn('needs.build.outputs.node_digest', restore['with']['key'])
            self.assertNotIn('restore-keys', restore['with'])
            self.assertEqual(steps['Install Node dependencies']['if'], "steps.node_restore.outputs.verified != 'true'")
            self.assertEqual(steps['Install Node dependencies']['run'], 'npm ci')

    def test_node_install_integrity_and_cache_miss(self):
        import io
        import os
        from unittest.mock import patch
        spec = importlib.util.spec_from_file_location('node_install', ROOT / 'scripts/ci/node-install.py')
        node = importlib.util.module_from_spec(spec)
        spec.loader.exec_module(node)
        self.assertFalse(node.public_lock({'packages': {'': {}, 'a': {'resolved': 'file:../a'}}}))
        with tempfile.TemporaryDirectory() as directory:
            previous = Path.cwd()
            try:
                os.chdir(directory)
                Path('package-lock.json').write_text(json.dumps({'packages': {'': {}, 'a': {
                    'resolved': 'https://registry.npmjs.org/a', 'integrity': 'sha512-fixture'}}}))
                Path('node_modules').mkdir()
                Path('node_modules/sample').write_text('fixture')
                archive = Path('cache.tar')
                output = io.StringIO()
                with patch.object(node, 'runtime', return_value='fixture'):
                    node.run('restore', archive, output)
                    self.assertEqual(output.getvalue(), '')
                    with patch.object(node.subprocess, 'run', side_effect=subprocess.TimeoutExpired('tar', 30)):
                        node.run('prepare', archive, output)
                    self.assertEqual(output.getvalue(), '')
                    node.run('prepare', archive, output)
                    digest = node.fingerprint(archive)
                    Path('node_modules').rename('original')
                    with patch.object(node, 'os') as env:
                        env.environ = {'NODE_RUNTIME': 'fixture', 'NODE_DIGEST': digest}
                        raw = archive.read_bytes()
                        archive.write_bytes(raw + b'extra')
                        node.run('restore', archive, output)
                        self.assertFalse(Path('node_modules').exists())
                        self.assertNotIn('verified=true', output.getvalue())
                        archive.write_bytes(raw)
                        node.run('restore', archive, output)
                        self.assertEqual(Path('node_modules/sample').read_text(), 'fixture')
                        self.assertIn('verified=true', output.getvalue())
            finally:
                os.chdir(previous)

    def test_file_partition_refuses_unsupported_discovery_and_empty_shards(self):
        with tempfile.TemporaryDirectory() as directory:
            root = Path(directory)
            (root / 'phpunit.xml').write_text('<phpunit><testsuites><testsuite><unknown>tests</unknown>'
                                            '</testsuite></testsuites></phpunit>')
            with self.assertRaises(ValueError):
                shards.partition(root, 6)

    def test_agent_entry_point_stays_short_and_scoped_with_preserved_safety_reference(self):
        guide = (ROOT / 'README_FOR_AGENTS.md').read_text()
        self.assertLessEqual(len(guide.splitlines()), 160)
        self.assertIn('not a mandatory duplicate of CI', guide)
        self.assertIn('docs/agents/operating-reference.md', guide)
        self.assertIn('Never bypass required checks', guide)
        self.assertIn('README_FOR_AGENTS.md', (ROOT / 'AGENTS.md').read_text())
        self.assertTrue((ROOT / 'docs/agents/operating-reference.md').is_file())


if __name__ == '__main__':
    unittest.main()
