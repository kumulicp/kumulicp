<?php

namespace App\Exceptions;

/**
 * The registrar has taken the request but not finished it. Nothing is invoiced yet: that happens once it has.
 */
class RegistrarOperationPendingException extends DomainRegistrationException {}
