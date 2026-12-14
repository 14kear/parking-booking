<?php

namespace App\Livewire;

use App\Models\ServiceOrder;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class ServiceOrderCard extends Component
{
    public ServiceOrder $order;

    #[Locked]
    public array $employees = [];

    public string $employeeId = '';

    public string $comment = '';

    public function change(string $status): void
    {
        $user = auth()->user();
        abort_unless($user && ($user->isManager() || $this->order->isAssignedTo($user)), 403);
        $this->resetValidation();
        $this->order->changeStatus($user, [
            'status' => $status,
            'employee_id' => $this->employeeId ?: null,
            'comment' => filled($this->comment) ? $this->comment : null,
        ]);
        $this->order->refresh();
        $this->reset('employeeId', 'comment');
    }

    public function render(): View
    {
        $user = auth()->user();
        abort_unless($user, 403);
        $executor = $this->order->isAssignedTo($user);
        $canView =
            $user->isManager() ||
            $executor ||
            ($user->role === 'client' && $this->order->booking->user_id === $user->id);
        abort_unless($canView, 403);

        return view('livewire.service-order-card', [
            'staff' => $user->isManager(),
            'executor' => $executor,
            'nextStep' => ServiceOrder::WORK_STEPS[$this->order->status] ?? null,
        ]);
    }
}
