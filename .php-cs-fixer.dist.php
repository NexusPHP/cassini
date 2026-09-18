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

use Nexus\CsConfig\Factory;
use Nexus\CsConfig\Ruleset\Nexus83;
use PhpCsFixer\Config\RuleCustomisationPolicyInterface;
use PhpCsFixer\Finder;

$finder = Finder::create()
    ->files()
    ->in([
        __DIR__.'/src',
        __DIR__.'/tests',
    ])
    ->append([
        __FILE__,
        __DIR__.'/structarmed.php',
    ])
;

$ruleCustomisers = new class implements RuleCustomisationPolicyInterface {
    private const array FILES_WITH_LITERALS_NAMED_LIKE_GLOBAL_CLASSES = [
        '/src/Assertion/Attribute.php',
        '/src/Assertion/AttributeStatement.php',
        '/src/Metadata/AttributeAuthorityDescriptor.php',
        '/src/Metadata/IdpSsoDescriptor.php',
        '/src/Protocol/AttributeQuery.php',
        '/structarmed.php',
    ];

    #[Override]
    public function getPolicyVersionForCache(): string
    {
        return hash_file('xxh128', __FILE__);
    }

    #[Override]
    public function getRuleCustomisers(): array
    {
        return [
            'class_keyword' => static function (SplFileInfo $file): bool {
                foreach (self::FILES_WITH_LITERALS_NAMED_LIKE_GLOBAL_CLASSES as $suffix) {
                    if (str_ends_with($file->getPathname(), $suffix)) {
                        return false;
                    }
                }

                return true;
            },
        ];
    }
};

$overrides = [
    'single_line_empty_body' => false,
];
$options = [
    'finder' => $finder,
    'cacheFile' => 'build/.php-cs-fixer.cache',
    'ruleCustomisers' => $ruleCustomisers,
];

return Factory::create(new Nexus83(), $overrides, $options)->forLibrary(
    'Cassini',
    'John Paul E. Balandan, CPA',
    'paulbalandan@gmail.com',
    2026,
);
