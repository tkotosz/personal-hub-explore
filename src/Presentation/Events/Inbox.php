<?php

declare(strict_types=1);

namespace App\Presentation\Events;

use AMQPChannel;
use AMQPException;
use Closure;
use Throwable;
use Tkotosz\CloudEventsOutbox\Amqp\AmqpConsumer;

/**
 * The service's queue on the message broker. The broker is connected to when it is first used, not when the worker is
 * made: the worker reads the activities without it too.
 */
final class Inbox
{
    private ?AmqpConsumer $consumer = null;

    /** @param Closure(): AMQPChannel $connect */
    public function __construct(private readonly Closure $connect, private readonly HandleEvent $handle)
    {
    }

    /**
     * Declares the exchange and the queue with its bindings. Safe to run again.
     *
     * @throws AMQPException
     */
    public function setUp(): void
    {
        $this->consumer()->setUp();
    }

    /**
     * @param int<1, max> $most so a stop never waits long
     * @return int how many waiting events were handled
     * @throws Throwable the event that could not be handled stays on the queue
     */
    public function receive(int $most): int
    {
        return $this->consumer()->receive($this->handle, $most);
    }

    /** @throws AMQPException */
    private function consumer(): AmqpConsumer
    {
        return $this->consumer ??= new AmqpConsumer(
            ($this->connect)(),
            Subscriptions::QUEUE,
            Subscriptions::PATTERNS,
        );
    }
}
