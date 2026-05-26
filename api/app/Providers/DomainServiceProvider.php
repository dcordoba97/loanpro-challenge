<?php

declare(strict_types=1);

namespace App\Providers;

use App\Channels\EmailChannelSender;
use App\Channels\PushChannelSender;
use App\Channels\SmsChannelSender;
use App\Domain\Contracts\ChannelSelectionStrategyInterface;
use App\Domain\Contracts\MessageRepositoryInterface;
use App\Domain\Contracts\NotificationLogRepositoryInterface;
use App\Domain\Contracts\UserProviderInterface;
use App\Domain\Services\ChannelSenderFactory;
use App\Domain\Strategy\IntersectSubscribedChannelsStrategy;
use App\Repositories\EloquentMessageRepository;
use App\Repositories\EloquentNotificationLogRepository;
use App\Repositories\EloquentUserProvider;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Container wiring for the notification domain.
 *
 * Responsibilities:
 *  - Construct each channel sender with its logger + simulate-failure flag.
 *  - Tag the three concrete senders under `channel.senders` so the factory
 *    can resolve them all at once via the container's tag iterator.
 *  - Bind {@see ChannelSenderFactory} as the single resolver entry-point.
 *
 * Repository, strategy, and user-provider bindings will be added in later
 * tasks (T17, T18) as their implementations land.
 */
final class DomainServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->bindChannelSenders();

        $this->app->singleton(ChannelSenderFactory::class, function (Application $app): ChannelSenderFactory {
            return new ChannelSenderFactory($app->tagged('channel.senders'));
        });

        $this->app->singleton(ChannelSelectionStrategyInterface::class, function (): ChannelSelectionStrategyInterface {
            // Empty allow-list = every category accepts every channel.
            // Wire per-category restrictions here when product requires them.
            return new IntersectSubscribedChannelsStrategy();
        });

        $this->app->bind(MessageRepositoryInterface::class, EloquentMessageRepository::class);
        $this->app->bind(NotificationLogRepositoryInterface::class, EloquentNotificationLogRepository::class);
        $this->app->bind(UserProviderInterface::class, EloquentUserProvider::class);
    }

    private function bindChannelSenders(): void
    {
        $this->app->singleton(SmsChannelSender::class, function (Application $app): SmsChannelSender {
            return new SmsChannelSender(
                $app->make(LoggerInterface::class),
                (bool) config('notifications.channels.sms.simulate_failure', false),
            );
        });

        $this->app->singleton(EmailChannelSender::class, function (Application $app): EmailChannelSender {
            return new EmailChannelSender(
                $app->make(LoggerInterface::class),
                (bool) config('notifications.channels.email.simulate_failure', false),
            );
        });

        $this->app->singleton(PushChannelSender::class, function (Application $app): PushChannelSender {
            return new PushChannelSender(
                $app->make(LoggerInterface::class),
                (bool) config('notifications.channels.push.simulate_failure', false),
            );
        });

        $this->app->tag(
            [
                SmsChannelSender::class,
                EmailChannelSender::class,
                PushChannelSender::class,
            ],
            'channel.senders',
        );
    }
}
