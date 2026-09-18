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

namespace Nexus\Cassini\Assertion;

/**
 * Action namespace URI defined by SAML 2.0.
 *
 * @see https://docs.oasis-open.org/security/saml/v2.0/saml-core-2.0-os.pdf SAML core §8.1
 */
enum ActionNamespace: string
{
    case ReadWriteExecuteDeleteControl = 'urn:oasis:names:tc:SAML:1.0:action:rwedc';
    case ReadWriteExecuteDeleteControlWithNegation = 'urn:oasis:names:tc:SAML:1.0:action:rwedc-negation';
    case GetHeadPutPost = 'urn:oasis:names:tc:SAML:1.0:action:ghpp';
    case UnixFilePermissions = 'urn:oasis:names:tc:SAML:1.0:action:unix';
}
