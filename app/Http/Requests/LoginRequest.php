<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Credentials for the token exchange. Only shape is validated here; whether the
 * pair is correct is decided in the controller (401), not by a validation rule,
 * so a wrong password never reads like a malformed request.
 *
 * Messages come from lang/{en,ar}/validation.php ("custom" block), so the
 * response language follows the ?lang parameter.
 */
class LoginRequest extends FormRequest
{
  /**
   * Logging in is open to everyone.
   */
  public function authorize(): bool
  {
    return true;
  }

  /**
   * Same normalization as registration, so login works whatever the client's
   * keyboard produced.
   */
  protected function prepareForValidation(): void
  {
    if ($this->has('email')) {
      $this->merge(['email' => strtolower(trim((string) $this->input('email')))]);
    }
  }

  /**
   * @return array<string, mixed>
   */
  public function rules(): array
  {
    return [
      // Same rule as registration: the RFC 5322 shape and the domain's mail
      // records are checked before the credential lookup, so a malformed or
      // dead-domain address reads as 422 instead of the generic 401. Each
      // attempt pays one DNS lookup.
      'email' => ['required', 'string', 'email:rfc,dns', 'max:255'],
      'password' => ['required', 'string'],
      'device_name' => ['sometimes', 'nullable', 'string', 'max:100'],
    ];
  }
}
