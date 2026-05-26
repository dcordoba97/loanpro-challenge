<?php

declare(strict_types=1);

namespace App\Domain\Services;

use App\Domain\Contracts\ChannelSenderInterface;
use App\Domain\Enums\ChannelType;
use RuntimeException;

/**
 * Resolves the {@see ChannelSenderInterface} for a given {@see ChannelType}.
 *
 * Constructed from the set of tagged senders bound by DomainServiceProvider.
 * Callers never branch on channel type — they hand the factory a ChannelType
 * and get back the sender. Adding a new channel is a tagged binding, never an
 * edit here.
 *
 * @internal Factory pattern: data-driven map, zero switch/match in callers.
 */
final class ChannelSenderFactory
{
    /** @var array<string, ChannelSenderInterface> keyed by ChannelType->value */
    private array $map;

    /**
     * @param iterable<ChannelSenderInterface> $senders
     */
    public function __construct(iterable $senders)
    {
        $this->map = [];
        foreach ($senders as $sender) {
            $this->map[$sender->type()->value] = $sender;
        }
    }

    public function for(ChannelType $type): ChannelSenderInterface
    {
        if (! isset($this->map[$type->value])) {
            throw new RuntimeException("No sender registered for channel: {$type->value}");
        }

        return $this->map[$type->value];
    }
}
