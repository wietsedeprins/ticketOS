<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domain\Payments\Exceptions\ProviderRejected;
use App\Domain\Payments\Sandbox\SandboxPayment;
use App\Domain\Payments\Sandbox\SandboxPsp;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The hosted payment page of the sandbox PSP: plays the role of a real
 * provider's checkout. The buyer picks an outcome; the PSP then sends a
 * signed webhook and redirects back. The redirect carries no status: the
 * storefront asks the server, which asks the PSP.
 */
final class SandboxCheckoutController extends Controller
{
    public function __construct(private readonly SandboxPsp $psp) {}

    public function show(string $ref): View
    {
        $payment = $this->find($ref);

        return view('sandbox.checkout', ['payment' => $payment, 'outcomes' => SandboxPsp::OUTCOMES]);
    }

    public function complete(Request $request, string $ref): RedirectResponse
    {
        $validated = $request->validate(['outcome' => ['required', Rule::in(SandboxPsp::OUTCOMES)]]);
        $payment = $this->find($ref);

        try {
            $payment = $this->psp->complete($payment->ref, $validated['outcome']);
        } catch (ProviderRejected) {
            abort(404);
        }

        return redirect()->away($payment->redirect_url);
    }

    private function find(string $ref): SandboxPayment
    {
        if (! config('ticketos.payments.sandbox_enabled') || preg_match('/^sbx_tr_[a-z0-9]{20}$/', $ref) !== 1) {
            abort(404);
        }

        return SandboxPayment::query()->where('ref', $ref)->firstOrFail();
    }
}
