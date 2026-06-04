<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Sixersoft\Eps\Facades\EPS;

class PaymentController extends Controller
{
    /**
     * Show a simple checkout page (demo product).
     */
    public function checkout()
    {
        return view('checkout'); // Create your own view
    }

    /**
     * Start EPS payment.
     */
    public function pay(Request $request)
    {
        $result = EPS::initializePayment([
            // Amount + Currency (the magic happens here if conversion enabled)
            'amount' => $request->input('amount', 150),
            'currency' => $request->input('currency', 'BDT'), // or 'USD'

            // Customer
            'customer_name' => $request->input('name', 'Test User'),
            'customer_email' => $request->input('email', 'test@example.com'),
            'customer_phone' => $request->input('phone', '01911223344'),
            'customer_address' => $request->input('address', 'Uttara, Dhaka'),
            'customer_city' => 'Dhaka',
            'customer_state' => 'Dhaka',
            'customer_postcode' => '1230',

            // Callbacks - CHANGE THESE TO YOUR ROUTES
            'success_url' => route('payment.success'),
            'fail_url' => route('payment.fail'),
            'cancel_url' => route('payment.cancel'),

            'product_name' => 'Demo Product',
            'customer_order_id' => 'ORD-' . time(),
        ]);

        if ($result['success']) {
            // Save merchant_transaction_id in session or DB for later verification
            session(['eps_merchant_txn_id' => $result['merchant_transaction_id']]);

            return redirect()->away($result['redirect_url']);
        }

        return back()->with('error', $result['message'] ?? 'Payment initialization failed.');
    }

    public function success(Request $request)
    {
        $txnId = $request->get('merchantTransactionId') ?? session('eps_merchant_txn_id');

        $verification = EPS::verifyTransaction($txnId);

        session()->forget('eps_merchant_txn_id');

        if ($verification['success']) {
            // TODO: Mark order as paid in your database
            return view('payment.success', ['data' => $verification]);
        }

        return view('payment.failed', ['data' => $verification]);
    }

    public function fail(Request $request)
    {
        $txnId = $request->get('merchantTransactionId') ?? session('eps_merchant_txn_id');
        $verification = $txnId ? EPS::verifyTransaction($txnId) : null;

        return view('payment.failed', ['data' => $verification]);
    }

    public function cancel(Request $request)
    {
        return view('payment.cancelled');
    }
}
