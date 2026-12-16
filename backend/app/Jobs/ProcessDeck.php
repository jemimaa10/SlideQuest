<?php

namespace App\Jobs;

use App\Models\Deck;
use App\Pipeline\DeckPipeline;
use App\Pipeline\PipelineException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs the slide pipeline for one uploaded deck, off the web request.
 *
 * When the AI is busy (free quota used up, overloaded, no connection) the deck waits
 * in the queue and is tried again by itself a few minutes later, instead of failing.
 */
class ProcessDeck implements ShouldQueue
{
    use Queueable;

    /** Seconds to wait before each new try while the AI is busy. */
    public const BUSY_DELAYS = [60, 180, 420, 900];

    public int $tries = 5;

    public int $timeout = 600;

    public function __construct(public int $deckId)
    {
    }

    public function handle(DeckPipeline $pipeline): void
    {
        $deck = Deck::find($this->deckId);
        if ($deck === null) {
            return;
        }
        $deck->update(['status' => Deck::PROCESSING, 'error' => null, 'retry_at' => null]);

        try {
            $pipeline->run($deck);
        } catch (PipelineException $e) {
            $tried = $this->attempts();
            if ($e->busy && $tried <= count(self::BUSY_DELAYS)) {
                $delay = self::BUSY_DELAYS[$tried - 1];
                $deck->update(['status' => Deck::QUEUED, 'error' => $e->getMessage(), 'retry_at' => now()->addSeconds($delay)]);
                $this->release($delay);

                return;
            }
            $deck->update(['status' => Deck::FAILED, 'error' => $e->getMessage()]);
        } catch (Throwable $e) {
            Log::error('Deck processing failed', ['deck' => $deck->id, 'exception' => $e]);
            $deck->update(['status' => Deck::FAILED, 'error' => __('app.decks.failed_generic')]);
        }
    }

    /**
     * The queue gave up on the job: it ran past $timeout, the worker was stopped
     * mid-job, or it ran out of memory. handle()'s own catch never ran, so the
     * deck would stay "processing" for good without this.
     */
    public function failed(?Throwable $e): void
    {
        Log::error('Deck job failed', ['deck' => $this->deckId, 'exception' => $e]);
        Deck::whereKey($this->deckId)
            ->whereIn('status', [Deck::QUEUED, Deck::PROCESSING])
            ->update(['status' => Deck::FAILED, 'error' => __('app.decks.failed_interrupted')]);
    }
}
