<?php

declare(strict_types=1);

namespace Modules\Marketing\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Shared by ProjectController and DocumentController — both accept the same
 * optional `?version=` query string to browse a project's docs under a
 * specific registered version instead of its default.
 */
final class ViewDocsRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'version' => ['nullable', 'string'],
        ];
    }

    public function version(): ?string
    {
        return $this->validated('version');
    }

    /**
     * These pages are response-cached, redirects included. Laravel's redirect back goes to the
     * Referer, so anyone could cache a redirect to their own site for every later visitor.
     */
    protected function failedValidation(Validator $validator): never
    {
        throw new NotFoundHttpException;
    }
}
