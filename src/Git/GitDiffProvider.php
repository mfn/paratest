<?php

declare(strict_types=1);

namespace ParaTest\Git;

use RuntimeException;
use Symfony\Component\Process\Process;

use function array_filter;
use function array_map;
use function array_values;
use function explode;
use function trim;

/** @internal */
final class GitDiffProvider
{
    public const string DEFAULT_DIFF_FILTER = 'AM';
    public const string FALLBACK_BASE       = 'origin/master';

    /** @param non-empty-string $cwd */
    public function __construct(
        private readonly string $cwd,
    ) {
    }

    /**
     * Get the default base branch reference.
     *
     * Tries `git symbolic-ref refs/remotes/origin/HEAD` first,
     * falls back to 'origin/master'.
     *
     * @return non-empty-string
     */
    public function getDefaultBase(): string
    {
        try {
            $output = trim($this->runGitCommand(['symbolic-ref', 'refs/remotes/origin/HEAD']));

            if ($output === '') {
                return self::FALLBACK_BASE;
            }

            return $output;
        } catch (RuntimeException) {
            return self::FALLBACK_BASE;
        }
    }

    /**
     * Resolve a base reference to the merge-base with HEAD.
     *
     * @param non-empty-string $base
     *
     * @return non-empty-string
     */
    public function resolveBase(string $base): string
    {
        $output = trim($this->runGitCommand(['merge-base', $base, 'HEAD']));
        if ($output === '') {
            throw new RuntimeException("Could not resolve merge-base for '{$base}' and HEAD");
        }

        return $output;
    }

    /**
     * Get the list of changed file paths relative to the repository root.
     *
     * @param non-empty-string       $base   The resolved base commit/branch
     * @param non-empty-string       $filter The git --diff-filter value (e.g. 'AM')
     * @param list<non-empty-string> $paths  Optional paths to scope the diff
     *
     * @return list<non-empty-string>
     */
    public function getChangedFiles(string $base, string $filter, array $paths = []): array
    {
        $args = [
            '--no-pager',
            'diff',
            $base,
            '--no-ext-diff',
            '--no-color',
            '--name-only',
            '--diff-filter=' . $filter,
        ];

        if ($paths !== []) {
            $args[] = '--';
            foreach ($paths as $path) {
                $args[] = $path;
            }
        }

        $output = $this->runGitCommand($args);
        $lines  = explode("\n", trim($output));

        return array_values(array_filter(array_map(trim(...), $lines), static fn (string $line): bool => $line !== ''));
    }

    /** @param list<string> $args */
    private function runGitCommand(array $args): string
    {
        $process = new Process(['git', ...$args], $this->cwd);
        $process->mustRun();

        return $process->getOutput();
    }
}
