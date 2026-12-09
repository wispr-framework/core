<?php

declare(strict_types=1);

namespace Wispr\Console;

/**
 * Where a command writes. A stream, not echo: a test reads what the command
 * said, and a command stays testable without capturing the process output.
 */
final class Output
{
    /** @var resource */
    private $out;

    /** @var resource */
    private $err;

    /**
     * @param resource|null $out defaults to stdout
     * @param resource|null $err defaults to stderr
     */
    public function __construct($out = null, $err = null)
    {
        $stdout = $out ?? fopen('php://stdout', 'w');
        $stderr = $err ?? fopen('php://stderr', 'w');

        // php://output always resolves, in every SAPI; the STDOUT and STDERR
        // constants exist in the CLI only, and a console object built by mistake
        // under FPM must not die of an undefined constant.
        $this->out = $stdout === false ? (fopen('php://output', 'w') ?: throw new \RuntimeException('no output stream')) : $stdout;
        $this->err = $stderr === false ? (fopen('php://output', 'w') ?: throw new \RuntimeException('no error stream')) : $stderr;
    }

    public function line(string $text = ''): void
    {
        fwrite($this->out, $text . PHP_EOL);
    }

    /** A dim aside: still stdout, but not the result. */
    public function note(string $text): void
    {
        fwrite($this->out, '  ' . $text . PHP_EOL);
    }

    public function error(string $text): void
    {
        fwrite($this->err, $text . PHP_EOL);
    }
}
