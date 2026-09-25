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

namespace Nexus\Cassini\Binding;

/**
 * Fault code of SOAP 1.1.
 *
 * @see https://www.w3.org/TR/2000/NOTE-SOAP-20000508/#_Toc478383510 SOAP 1.1 §4.4.1
 */
enum SoapFaultCode: string
{
    case VersionMismatch = 'VersionMismatch';
    case MustUnderstand = 'MustUnderstand';
    case Client = 'Client';
    case Server = 'Server';
}
