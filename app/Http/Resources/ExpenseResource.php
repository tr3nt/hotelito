<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Expense
 */
class ExpenseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'category_icon' => $this->category->icon(),
            'category_color' => $this->category->color(),
            'method' => $this->method->value,
            'method_label' => $this->method->label(),
            'method_icon' => $this->method->icon(),
            'method_color' => $this->method->color(),
            'description' => $this->description,
            'amount' => (float) $this->amount,
            'expense_date' => $this->expense_date->toDateString(),
            'reference' => $this->reference,
            'notes' => $this->notes,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
        ];
    }
}
