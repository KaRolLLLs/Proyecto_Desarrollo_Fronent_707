<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RecordsChanged implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public string $module)
    {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('records.'.$this->module)];
    }

    public function broadcastAs(): string
    {
        return 'records.changed';
    }

    public function broadcastWith(): array
    {
        return ['module' => $this->module];
    }
}
