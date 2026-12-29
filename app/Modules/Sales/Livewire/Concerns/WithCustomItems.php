<?php

namespace App\Modules\Sales\Livewire\Concerns;

use App\Modules\Core\Support\Money;
use App\Modules\Sales\Support\CustomItem;
use Illuminate\Validation\ValidationException;

/**
 * The "+" button next to the product search: a free line with any description and price
 * (extra lenses, maintenance, ...). The cart line is only a request; SaleService re-validates it.
 */
trait WithCustomItems
{
    public bool $showCustom = false;

    /** @var array{name:string, price:string} */
    public array $custom = ['name' => '', 'price' => ''];

    /** Validate the typed description and price. @return array{name:string, price:int} */
    protected function readCustomItem(): array
    {
        $this->resetErrorBag(['custom.name', 'custom.price']);
        $name = trim($this->custom['name']);
        $price = trim($this->custom['price']);
        $errors = [];
        if ($name === '' || mb_strlen($name) > 150) {
            $errors['custom.name'] = __('Enter a description for the free item.');
        }
        if ($price === '' || ! Money::isValid($price) || Money::parse($price) <= 0 || Money::parse($price) > 1000000000) {
            $errors['custom.price'] = __('Enter a price for the free item.');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return ['name' => $name, 'price' => Money::parse($price)];
    }

    /** A cart key that cannot collide with a product id. */
    protected function nextCustomKey(): string
    {
        $n = 1;
        while (isset($this->cart['c'.$n])) {
            $n++;
        }

        return 'c'.$n;
    }

    protected function customProductId(): int
    {
        return CustomItem::product()->id;
    }
}
