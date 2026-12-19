<?php

namespace App\Tests\EventListener;

use App\Badge\Model\CacheableBadge;
use App\Badge\Model\Image;
use App\Badge\Model\UseCase\CreateErrorBadge;
use App\Badge\Service\ImageFactory;
use App\EventListener\BadgeSubscriber;
use PHPUnit\Framework\TestCase;
use Prophecy\PhpUnit\ProphecyTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

final class BadgeSubscriberTest extends TestCase
{
    use ProphecyTrait;

    private Request $request;

    private Image $img;

    private BadgeSubscriber $badgeSubscriber;

    protected function setUp(): void
    {
        $this->request = Request::create('/');

        $errorBadge = $this->prophesize(CacheableBadge::class);

        $useCase = $this->prophesize(CreateErrorBadge::class);
        $useCase->createErrorBadge(new \Exception('An exception msg'), 'svg')->willReturn($errorBadge);

        $this->img = Image::create('img', 'content');

        $imgFactory = $this->prophesize(ImageFactory::class);
        $imgFactory->createFromBadge($errorBadge)->willReturn($this->img);

        $this->badgeSubscriber = new BadgeSubscriber($useCase->reveal(), $imgFactory->reveal());
    }

    public function testItIsSubscribedToKernelExceptionEvent(): void
    {
        self::assertArrayHasKey(KernelEvents::EXCEPTION, $this->badgeSubscriber::getSubscribedEvents());
    }

    public function testDontHandleErrorsForNotBadgeControllers(): void
    {
        $this->request->attributes->set('_controller', 'notABadgeController');
        $exception = new \Exception('An exception msg');
        $kernel = $this->createMock(HttpKernelInterface::class);
        $event = new ExceptionEvent($kernel, $this->request, 1, $exception);

        $this->badgeSubscriber->onKernelException($event);
        self::assertEmpty($event->getResponse());
    }

    public function testHandleErrorsForBadgeControllers(): void
    {
        $exception = new \Exception('An exception msg');
        $kernel = $this->createMock(HttpKernelInterface::class);
        $event = new ExceptionEvent($kernel, $this->request, 1, $exception);
        $event->setResponse(new Response($this->img, Response::HTTP_INTERNAL_SERVER_ERROR));

        $this->request->attributes->set('_controller', 'App\Controller\Badge\ABadgeController');

        $this->badgeSubscriber->onKernelException($event);
        self::assertEquals(500, $event->getResponse()->getStatusCode());
    }
}
