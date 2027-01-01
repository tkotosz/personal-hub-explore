<?php

declare(strict_types=1);

namespace App\Presentation\Events;

use App\Application\NoteOffSite\Data\OffSiteChange;
use App\Application\NoteOffSite\NoteOffSite;
use CloudEvents\V1\CloudEventInterface;
use OpenTelemetry\API\Globals;
use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\API\Trace\SpanKind;
use OpenTelemetry\API\Trace\StatusCode;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipelines;

/**
 * The way in for events: each event the worker takes from the queue, handled by the use case for its type, inside a
 * consumer span that continues the trace of the change that recorded it. One that comes twice is handled twice: it does
 * no harm (`NoteIt`). A use case's `BrokenPipe` throws, so the message goes back on the queue and is tried again in a
 * later round.
 */
final readonly class HandleEvent
{
    public function __construct(private Pipelines $pipelines, private LoggerInterface $logger)
    {
    }

    /** @throws Throwable what the work throws: the event stays on the queue */
    public function __invoke(CloudEventInterface $event): void
    {
        $parent = TraceContextPropagator::getInstance()->extract(array_filter([
            'traceparent' => $event->getExtension('traceparent'),
            'tracestate' => $event->getExtension('tracestate'),
        ], is_string(...)));
        $span = Globals::tracerProvider()->getTracer('explore')
            ->spanBuilder('consume ' . $event->getType())
            ->setSpanKind(SpanKind::KIND_CONSUMER)
            ->setParent($parent)
            ->startSpan();
        $scope = $span->activate();
        try {
            $this->work($event);
            $this->logger->info('Event handled', ['eventType' => $event->getType(), 'eventId' => $event->getId()]);
        } catch (Throwable $exception) {
            $span->recordException($exception);
            $span->setStatus(StatusCode::STATUS_ERROR, $exception->getMessage());
            throw $exception;
        } finally {
            $scope->detach();
            $span->end();
        }
    }

    /** @throws RuntimeException when the use case's store is down */
    private function work(CloudEventInterface $event): void
    {
        $data = $event->getData();
        $id = is_array($data) ? $data['id'] ?? null : null;
        if (!is_string($id) || !in_array($event->getType(), Subscriptions::PATTERNS, true)) {
            return; // bound by mistake: nothing to do
        }
        $change = new OffSiteChange($id, $event->getType() === Subscriptions::KEPT_OFF);
        $result = $this->pipelines->run(NoteOffSite::class, $change);
        if ($result instanceof BrokenPipe) {
            throw new RuntimeException(
                "Handling {$event->getType()} broke: {$result->exception->getMessage()}",
                0,
                $result->exception,
            );
        }
    }
}
