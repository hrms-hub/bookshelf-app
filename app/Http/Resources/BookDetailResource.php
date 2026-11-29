<?php

namespace App\Http\Resources;

class BookDetailResource extends BookResource
{
    public function toArray($request): array
    {
        return array_merge(parent::toArray($request), [
            'reviews' => ReviewResource::collection($this->reviews),
        ]);
    }
}
