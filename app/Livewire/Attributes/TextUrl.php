<?php

namespace App\Livewire\Attributes;

use Attribute;
use Livewire\Attributes\Url;

/**
 * #[Url] for a property that holds text, like a filter.
 *
 * An address can send a list instead: `?search[]=a`, or `?search=["a"]`, which Livewire decodes into one.
 * Assigning a list to a string property is a 500, so a list is ignored here, like any other value the
 * filter does not know, and the property keeps its default.
 */
#[Attribute]
class TextUrl extends Url
{
    public function setValue($value, ?bool $nullable = false)
    {
        if (! is_array($value)) {
            parent::setValue($value, $nullable);
        }
    }
}
