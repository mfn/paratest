<?php

declare(strict_types=1);

namespace ParaTest\Tests\Unit\Git;

use ParaTest\Git\GitDiffProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;

use function file_put_contents;
use function mkdir;
use function sys_get_temp_dir;
use function uniqid;

use const DIRECTORY_SEPARATOR;

/** @internal */
#[CoversClass(GitDiffProvider::class)]
final class GitDiffProviderTest extends TestCase
{
    /** @var non-empty-string */
    private string $repoDir;

    protected function setUp(): void
    {
        $this->repoDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'paratest_git_test_' . uniqid();
        mkdir($this->repoDir, 0o777, true);

        $this->git('init');
        $this->git('config', 'user.email', 'test@test.com');
        $this->git('config', 'user.name', 'Test');

        // Create an initial commit so we have a valid HEAD
        file_put_contents($this->repoDir . DIRECTORY_SEPARATOR . 'initial.txt', 'initial');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Initial commit');
    }

    protected function tearDown(): void
    {
        (new Process(['rm', '-rf', $this->repoDir]))->mustRun();
    }

    public function testGetChangedFilesReturnsAddedFiles(): void
    {
        // Create a branch to diff against
        $this->git('checkout', '-b', 'feature');

        file_put_contents($this->repoDir . DIRECTORY_SEPARATOR . 'NewTest.php', '<?php // test');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Add new test');

        $provider     = new GitDiffProvider($this->repoDir);
        $base         = $provider->resolveBase('main');
        $changedFiles = $provider->getChangedFiles($base, 'A');

        self::assertContains('NewTest.php', $changedFiles);
        self::assertNotContains('initial.txt', $changedFiles);
    }

    public function testGetChangedFilesReturnsModifiedFiles(): void
    {
        $this->git('checkout', '-b', 'feature');

        file_put_contents($this->repoDir . DIRECTORY_SEPARATOR . 'initial.txt', 'modified content');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Modify file');

        $provider     = new GitDiffProvider($this->repoDir);
        $base         = $provider->resolveBase('main');
        $changedFiles = $provider->getChangedFiles($base, 'M');

        self::assertContains('initial.txt', $changedFiles);
    }

    public function testGetChangedFilesWithAMFilter(): void
    {
        $this->git('checkout', '-b', 'feature');

        // Add a new file
        file_put_contents($this->repoDir . DIRECTORY_SEPARATOR . 'AddedTest.php', '<?php // added');
        // Modify existing file
        file_put_contents($this->repoDir . DIRECTORY_SEPARATOR . 'initial.txt', 'modified');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Add and modify');

        $provider     = new GitDiffProvider($this->repoDir);
        $base         = $provider->resolveBase('main');
        $changedFiles = $provider->getChangedFiles($base, 'AM');

        self::assertContains('AddedTest.php', $changedFiles);
        self::assertContains('initial.txt', $changedFiles);
    }

    public function testGetChangedFilesReturnsEmptyWhenNoChanges(): void
    {
        $provider     = new GitDiffProvider($this->repoDir);
        $changedFiles = $provider->getChangedFiles('HEAD', 'AM');

        self::assertSame([], $changedFiles);
    }

    public function testGetChangedFilesWithPathScope(): void
    {
        $this->git('checkout', '-b', 'feature');

        mkdir($this->repoDir . DIRECTORY_SEPARATOR . 'tests', 0o777, true);
        mkdir($this->repoDir . DIRECTORY_SEPARATOR . 'src', 0o777, true);
        file_put_contents($this->repoDir . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'FooTest.php', '<?php');
        file_put_contents($this->repoDir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'Foo.php', '<?php');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Add files in subdirs');

        $provider     = new GitDiffProvider($this->repoDir);
        $base         = $provider->resolveBase('main');
        $changedFiles = $provider->getChangedFiles($base, 'A', ['tests']);

        self::assertContains('tests/FooTest.php', $changedFiles);
        self::assertNotContains('src/Foo.php', $changedFiles);
    }

    public function testResolveBaseThrowsForInvalidRef(): void
    {
        $provider = new GitDiffProvider($this->repoDir);

        $this->expectException(RuntimeException::class);
        $provider->resolveBase('nonexistent-branch-xyz');
    }

    public function testGetDefaultBaseFallsBackToOriginMaster(): void
    {
        // No remote configured, so symbolic-ref will fail
        $provider = new GitDiffProvider($this->repoDir);
        $base     = $provider->getDefaultBase();

        self::assertSame(GitDiffProvider::FALLBACK_BASE, $base);
    }

    public function testConstants(): void
    {
        self::assertSame('AM', GitDiffProvider::DEFAULT_DIFF_FILTER); // @phpstan-ignore staticMethod.alreadyNarrowedType
        self::assertSame('origin/master', GitDiffProvider::FALLBACK_BASE); // @phpstan-ignore staticMethod.alreadyNarrowedType
    }

    private function git(string ...$args): void
    {
        $process = new Process(['git', ...$args], $this->repoDir);
        $process->mustRun();
    }
}
