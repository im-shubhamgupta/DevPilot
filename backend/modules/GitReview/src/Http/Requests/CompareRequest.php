<?php

declare(strict_types=1);

namespace Modules\GitReview\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Modules\GitReview\Services\Git\RefName;

/**
 * Query for GET /repositories/{id}/compare.
 *
 * snapshot: base_ref + base_date vs head_ref + head_date.
 * range:    ref, from, to (what came into `ref` between the two days).
 * Optional: scope (feature|own|all, default own; feature needs snapshot), first_parent / no_merges (default true), authors[] (emails).
 */
class CompareRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $branch = function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! RefName::isValidBranchRef($value)) {
                $fail('Choose a branch from the list.');
            }
        };

        return [
            'mode' => ['required', 'in:snapshot,range'],
            'base_ref' => ['required_if:mode,snapshot', 'string', 'max:300', $branch],
            'base_date' => ['required_if:mode,snapshot', 'date_format:Y-m-d'],
            'head_ref' => ['required_if:mode,snapshot', 'string', 'max:300', $branch],
            'head_date' => ['required_if:mode,snapshot', 'date_format:Y-m-d'],
            'ref' => ['required_if:mode,range', 'string', 'max:300', $branch],
            'from' => ['required_if:mode,range', 'date_format:Y-m-d'],
            'to' => ['required_if:mode,range', 'date_format:Y-m-d', 'after_or_equal:from'],
            'scope' => ['sometimes', 'in:feature,own,all', function (string $attribute, mixed $value, Closure $fail): void {
                if ($value === 'feature' && $this->input('mode') === 'range') {
                    $fail('Feature work needs a base branch: use "Branch vs branch".');
                }
            }],
            'first_parent' => ['sometimes', 'boolean'],
            'no_merges' => ['sometimes', 'boolean'],
            'authors' => ['sometimes', 'array', 'max:50'],
            'authors.*' => ['string', 'max:255'],
        ];
    }

    /**
     * Input for CompareService::compare(); range mode is mapped onto base/head fields.
     *
     * @return array{mode: 'snapshot'|'range', base_ref: string, base_date: string, head_ref: string, head_date: string,
     *               scope: 'feature'|'own'|'all', first_parent: bool, no_merges: bool, authors: list<string>|null}
     */
    public function compareInput(): array
    {
        $range = $this->input('mode') === 'range';

        return [
            'mode' => $range ? 'range' : 'snapshot',
            'base_ref' => (string) $this->input($range ? 'ref' : 'base_ref'),
            'base_date' => (string) $this->input($range ? 'from' : 'base_date'),
            'head_ref' => (string) $this->input($range ? 'ref' : 'head_ref'),
            'head_date' => (string) $this->input($range ? 'to' : 'head_date'),
            'scope' => in_array($this->input('scope'), ['feature', 'all'], true) ? $this->input('scope') : 'own',
            'first_parent' => $this->boolean('first_parent', true),
            'no_merges' => $this->boolean('no_merges', true),
            'authors' => $this->has('authors') ? array_values(array_map('strval', (array) $this->input('authors'))) : null,
        ];
    }
}
