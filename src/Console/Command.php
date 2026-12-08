<?php

declare(strict_types=1);

namespace Wispr\Console;

/**
 * A console command. The map discovers the method that carries the attribute;
 * the class answers this contract, so the kernel never guesses a signature.
 */
interface Command
{
    public function run(Args $args, Output $output): int;
}
