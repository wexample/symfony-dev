<?php

declare(strict_types=1);

namespace Wexample\SymfonyDev\Tests\Unit\Service;

use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Wexample\SymfonyDev\Interface\SeederInterface;
use Wexample\SymfonyDev\Service\DatabaseResetService;
use Wexample\SymfonyDev\Service\SeedService;

class SeedServiceTest extends TestCase
{
    public function testTheOrmForgetsTheTruncatedRowsBeforeTheSeedersRun(): void
    {
        $calls = [];

        $reset = $this->createStub(DatabaseResetService::class);
        $reset->method('truncateAll')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'truncate';
        });

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('clear')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'clear';
        });
        $entityManager->method('flush')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'flush';
        });

        $seeder = $this->createStub(SeederInterface::class);
        $seeder->method('load')->willReturnCallback(static function () use (&$calls): array {
            $calls[] = 'load';

            return ['users' => 2];
        });

        $counts = (new SeedService($reset, $entityManager, [$seeder, $seeder]))->seed();

        $this->assertSame(['truncate', 'clear', 'load', 'load', 'flush'], $calls);
        $this->assertSame(['users' => 4], $counts);
    }
}
