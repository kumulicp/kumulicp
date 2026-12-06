<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Making the account of someone who registered failed, and whatever was made has been taken away
 * again. The reason, already reported, is the previous exception.
 */
class RegisteredUserNotCreated extends RuntimeException {}
