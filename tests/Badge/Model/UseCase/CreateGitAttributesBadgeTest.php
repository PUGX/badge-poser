<?php

/*
 * This file is part of the badge-poser package.
 *
 * (c) App\Tests <http://App\Tests.github.io/>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Badge\Model\UseCase;

use App\Badge\Model\Package as AppPackage;
use App\Badge\Model\PackageRepositoryInterface;
use App\Badge\Model\UseCase\CreateGitAttributesBadge;
use App\Badge\Service\ClientStrategy;
use App\Badge\ValueObject\Repository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CreateGitAttributesBadgeTest extends TestCase
{
    use ProphecyTrait;
    private CreateGitAttributesBadge $useCase;
    /** @var PackageRepositoryInterface&MockObject */
    private MockObject $repository;
    private MockHttpClient $client;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(PackageRepositoryInterface::class);
        $this->client = new MockHttpClient();
        $clientStrategy = $this->prophesize(ClientStrategy::class);

        $repoUrl = 'https://github.com/user/repository';
        $repositoryInfo = Repository::createFromRepositoryUrl($repoUrl);
        $clientStrategy->getRepositoryPrefix($repositoryInfo, $repoUrl)
            ->willReturn('https://raw.githubusercontent.com/user/repository');
        $this->useCase = new CreateGitAttributesBadge($this->repository, $this->client, $clientStrategy->reveal());
    }

    #[DataProvider('shouldCreateGitAttributesBadgeProvider')]
    public function testShouldCreateGitAttributesBadge(int $returnCode, string $expected): void
    {
        $package = $this->createMock(AppPackage::class);

        $this->repository
            ->method('fetchByRepository')
            ->willReturn($package);

        $package->expects($this->once())
            ->method('getRepository')
            ->willReturn('https://github.com/user/repository');

        $package->expects($this->once())
            ->method('getDefaultBranch')
            ->willReturn('master');

        $response = new MockResponse('', ['http_code' => $returnCode]);
        $this->client->setResponseFactory($response);

        $repository = 'PUGX/badge-poser';
        $badge = $this->useCase->createGitAttributesBadge($repository);
        self::assertEquals($expected, $badge->getStatus());
        self::assertSame(1, $this->client->getRequestsCount());
        self::assertSame('HEAD', $response->getRequestMethod());
        self::assertSame('https://raw.githubusercontent.com/user/repository/master/.gitattributes', $response->getRequestUrl());
    }

    public function testShouldCreateDefaultBadgeOnError(): void
    {
        $package = $this->createMock(AppPackage::class);

        $this->repository
            ->method('fetchByRepository')
            ->willReturn($package);

        $package->expects($this->once())
            ->method('getRepository')
            ->willThrowException(new \RuntimeException());

        $repository = 'PUGX/badge-poser';
        $badge = $this->useCase->createGitAttributesBadge($repository);

        self::assertEquals(' - ', $badge->getSubject());
        self::assertEquals(' - ', $badge->getStatus());
        self::assertEquals('#7A7A7A', $badge->getHexColor());
    }

    /**
     * @return array<int, array<int, int|string>>
     */
    public static function shouldCreateGitAttributesBadgeProvider(): array
    {
        return [
            [200, 'committed'],
            [404, 'uncommitted'],
            [500, 'checking'],
        ];
    }
}
