<?php

declare(strict_types=1);

/**
 * This file is part of Cassini.
 *
 * (c) 2026 John Paul E. Balandan, CPA <paulbalandan@gmail.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

use Boundwize\StructArmed\Architecture;
use Boundwize\StructArmed\Preset\Preset;

return Architecture::define()
    ->withPreset(Preset::PSR4())
    ->layer('Exception', 'src/Exception/')
    ->layer('Credential', 'src/Credential/')
    ->layer('Xml', 'src/Xml/')
    ->layer('Assertion', 'src/Assertion/')
    ->layer('Protocol', 'src/Protocol/')
    ->layer('Metadata', 'src/Metadata/')
    ->layer('Binding', 'src/Binding/')
    ->ruleset([
        'Exception' => [],
        'Credential' => ['Exception', 'Xml'],
        'Xml' => ['Exception', 'Credential'],
        'Assertion' => ['Exception', 'Xml'],
        'Protocol' => ['Exception', 'Xml', 'Assertion'],
        'Metadata' => ['Exception', 'Xml', 'Credential', 'Assertion', 'Protocol'],
        'Binding' => ['Exception', 'Xml', 'Credential', 'Protocol'],
    ])
    ->skipPathsForRuleset(['*tests*'])
    ->cacheDirectory('build/structarmed')
;
