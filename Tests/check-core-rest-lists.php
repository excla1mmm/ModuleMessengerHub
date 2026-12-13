<?php

declare(strict_types=1);

// Core REST v3 list contract (EGOR-122): Core list endpoints answer `{result: true, data: [...]}`, not
// `data.items`. The admin UI must unwrap them through listFrom(), read employees from /employees (their
// `id` is m_Users.id, the value rules store) and never leave a broken employee list looking empty.

$root = dirname(__DIR__);
$srcPath = $root . '/public/assets/js/src/module-messenger-hub-index.js';
$builtPath = $root . '/public/assets/js/module-messenger-hub-index.js';
$failures = [];

$fail = static function (string $message) use (&$failures): void {
    $failures[] = $message;
};

$src = (string)file_get_contents($srcPath);
$built = (string)file_get_contents($builtPath);
if ($src === '' || $built === '') {
    fwrite(STDERR, "admin UI JS not found\n");
    exit(1);
}

// 1. One helper unwraps Core's bare `data[]` and the `items` / `data` wrappers; no list is a distinct answer.
if (preg_match('/function listFrom\(data\) \{(.*?)\n    \}/s', $src, $m) !== 1) {
    $fail('listFrom() not found in the JS source');
} else {
    $body = $m[1];
    foreach (['Array.isArray(data)', 'Array.isArray(data.items)', 'Array.isArray(data.data)'] as $needle) {
        if (!str_contains($body, $needle)) {
            $fail('listFrom() does not handle: ' . $needle);
        }
    }
    if (!str_contains($body, 'return null;')) {
        $fail('listFrom() must return null for a payload without a list');
    }
}

// 2. Every Core list read goes through listFrom(); the employee list comes from /employees.
if (preg_match("/coreGet\([^;]*?data\.items/s", $src) === 1) {
    $fail('a coreGet() callback reads data.items (Core v3 answers a bare data[] list)');
}
if (preg_match_all("/coreGet\('([^']+)'/", $src, $paths) === false || $paths[1] === []) {
    $fail('no coreGet() calls found in the JS source');
}
$corePaths = $paths[1] ?? [];
if (!in_array('/employees', $corePaths, true)) {
    $fail('employees are not loaded from /pbxcore/api/v3/employees');
}
if (in_array('/extensions', $corePaths, true)) {
    $fail('/extensions is still used as the employee list (it has no user id)');
}
// The two list readers must unwrap the answer; a new coreGet() list read has to do the same.
if (preg_match_all('/coreGet\(/', $src, $coreCalls) !== false
    && count($coreCalls[0]) < 2) {
    $fail('expected at least two coreGet() list reads');
}
foreach (['function loadEmployees(done)', 'function loadProviders(done)'] as $reader) {
    $pos = strpos($src, $reader);
    if ($pos === false) {
        continue; // reported by the per-function checks below
    }
    if (strpos($src, 'listFrom(data)', $pos) === false) {
        $fail($reader . ' does not unwrap its answer with listFrom(data)');
    }
}

// 3. The employee list reads `id` (m_Users.id) and the name from user_username, and a broken answer
//    turns into the failure state with a retry instead of an empty «nothing found» dropdown.
if (preg_match('/function loadEmployees\(done\) \{(.*?)\n    \}\n/s', $src, $employees) !== 1) {
    $fail('loadEmployees() not found');
} else {
    $body = $employees[1];
    foreach (['Number(item.id)', 'item.user_username', 'listFrom(data)'] as $needle) {
        if (!str_contains($body, $needle)) {
            $fail('loadEmployees() does not use: ' . $needle);
        }
    }
    if (!str_contains($body, 'state.employeesFailed = list.length === 0;')) {
        $fail('loadEmployees() leaves an empty answer as a successful empty list');
    }
    if (!str_contains($body, 'state.employeesLoaded = list.length > 0;')) {
        $fail('loadEmployees() marks an empty list as loaded, so a retry can never run');
    }
}

if (preg_match('/function loadProviders\(done\) \{(.*?)\n    \}\n/s', $src, $providers) !== 1) {
    $fail('loadProviders() not found');
} else {
    $body = $providers[1];
    if (!str_contains($body, 'listFrom(data)')) {
        $fail('loadProviders() does not unwrap the provider list with listFrom()');
    }
    if (!str_contains($body, 'state.providersFailed = items === null;')) {
        $fail('loadProviders() does not report a shapeless answer as a failure');
    }
}

// 4. A late employee list repaints the bot chat rows, where the per-chat employee select lives.
if (substr_count($src, 'if (state.botsLoaded) { renderBots(); }') < 2) {
    $fail('the employee select in bot chats is not repainted after a late or retried employee list');
}

// 5. Both failed lists offer a retry in the rule wizard.
foreach (['retry-employees' => 'employeesFailed', 'retry-providers' => 'providersFailed'] as $action => $flag) {
    if (!str_contains($src, 'data-action="' . $action . '"')) {
        $fail('wizard has no ' . $action . ' link');
    }
    if (!str_contains($src, '$form.on(\'click.wizard\', \'[data-action="' . $action . '"]\'')) {
        $fail('wizard does not handle ' . $action);
    }
    if (!str_contains($src, 'state.' . $flag . ' ?')) {
        $fail('wizard does not style the field from state.' . $flag);
    }
}

// 6. The shipped ES5 carries the fix and is not stale.
if (!str_contains($built, 'listFrom')) {
    $fail('compiled JS is stale: no listFrom helper');
}
if (!str_contains($built, "'/employees'")) {
    $fail('compiled JS is stale: employees still not read from /employees');
}
if (preg_match("/coreGet\('\/extensions'/", $built) === 1) {
    $fail('compiled JS is stale: /extensions still used as the employee list');
}

if ($failures !== []) {
    fwrite(STDERR, implode(PHP_EOL, $failures) . PHP_EOL);
    exit(1);
}

echo "core REST v3 list contract OK\n";
