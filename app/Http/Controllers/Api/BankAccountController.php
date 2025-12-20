<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBankAccountRequest;
use App\Http\Requests\UpdateBankAccountRequest;
use App\Models\BankAccount;
use App\Models\Contact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BankAccountController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $query = BankAccount::with('contact');

        // Add search functionality
        if ($request->has('search')) {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('bank_name', 'like', "%{$search}%")
                  ->orWhere('account_number', 'like', "%{$search}%")
                  ->orWhereHas('contact', function ($contactQuery) use ($search) {
                      $contactQuery->where('name', 'like', "%{$search}%");
                  });
            });
        }

        // Filter by contact
        if ($request->has('contact_id')) {
            $query->where('contact_id', $request->get('contact_id'));
        }

        // Add pagination
        $perPage = $request->get('per_page', 15);
        $bankAccounts = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $bankAccounts,
            'message' => 'Bank accounts retrieved successfully'
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreBankAccountRequest $request): JsonResponse
    {
        $bankAccount = BankAccount::create($request->validated());
        $bankAccount->load('contact');

        return response()->json([
            'success' => true,
            'data' => $bankAccount,
            'message' => 'Bank account created successfully'
        ], 201);
    }

    /**
     * Display the specified resource.
     */
    public function show(BankAccount $bankAccount): JsonResponse
    {
        $bankAccount->load('contact');

        return response()->json([
            'success' => true,
            'data' => $bankAccount,
            'message' => 'Bank account retrieved successfully'
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateBankAccountRequest $request, BankAccount $bankAccount): JsonResponse
    {
        $bankAccount->update($request->validated());
        $bankAccount->load('contact');

        return response()->json([
            'success' => true,
            'data' => $bankAccount,
            'message' => 'Bank account updated successfully'
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(BankAccount $bankAccount): JsonResponse
    {
        $bankAccount->delete();

        return response()->json([
            'success' => true,
            'data' => null,
            'message' => 'Bank account deleted successfully'
        ]);
    }

    /**
     * Get bank accounts for a specific contact.
     */
    public function getByContact(Contact $contact): JsonResponse
    {
        $bankAccounts = $contact->bankAccounts;

        return response()->json([
            'success' => true,
            'data' => $bankAccounts,
            'message' => 'Contact bank accounts retrieved successfully'
        ]);
    }
}
