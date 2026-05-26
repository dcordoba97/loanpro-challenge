<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\DTOs\SendMessageDto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * HTTP-edge validation for POST /api/messages.
 *
 * Validates category_id against the seeded catalog and enforces a non-blank,
 * length-bounded body. Produces a SendMessageDto so the controller never sees
 * raw request input.
 */
final class SendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id'),
            ],
            'body' => [
                'required',
                'string',
                'min:1',
                'max:2000',
            ],
        ];
    }

    public function toDto(): SendMessageDto
    {
        return new SendMessageDto(
            categoryId: (int) $this->validated('category_id'),
            body: trim((string) $this->validated('body')),
        );
    }
}
