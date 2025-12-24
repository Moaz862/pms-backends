<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Final Settlement - {{ $settlement->settlement_number }}</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            font-size: 12px;
            line-height: 1.6;
            color: #333;
        }
        .header {
            text-align: center;
            margin-bottom: 30px;
            border-bottom: 3px solid #14b8a6;
            padding-bottom: 20px;
        }
        .header h1 {
            color: #14b8a6;
            margin: 0;
            font-size: 28px;
        }
        .header p {
            margin: 5px 0;
            color: #666;
        }
        .section {
            margin-bottom: 25px;
        }
        .section-title {
            background-color: #14b8a6;
            color: white;
            padding: 8px 12px;
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 15px;
        }
        .info-grid {
            display: table;
            width: 100%;
            margin-bottom: 10px;
        }
        .info-row {
            display: table-row;
        }
        .info-label {
            display: table-cell;
            width: 40%;
            padding: 6px;
            font-weight: bold;
            color: #555;
            border-bottom: 1px solid #eee;
        }
        .info-value {
            display: table-cell;
            width: 60%;
            padding: 6px;
            border-bottom: 1px solid #eee;
        }
        .financial-table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        .financial-table th {
            background-color: #f3f4f6;
            padding: 10px;
            text-align: left;
            font-weight: bold;
            border: 1px solid #ddd;
        }
        .financial-table td {
            padding: 8px;
            border: 1px solid #ddd;
        }
        .amount-positive {
            color: #10b981;
            font-weight: bold;
        }
        .amount-negative {
            color: #ef4444;
            font-weight: bold;
        }
        .total-section {
            background-color: #f9fafb;
            padding: 20px;
            margin-top: 20px;
            border: 2px solid #14b8a6;
            text-align: center;
        }
        .total-amount {
            font-size: 32px;
            font-weight: bold;
            margin: 10px 0;
        }
        .total-label {
            font-size: 16px;
            color: #666;
            margin-bottom: 5px;
        }
        .status-badge {
            display: inline-block;
            padding: 5px 15px;
            border-radius: 5px;
            font-size: 11px;
            font-weight: bold;
        }
        .status-calculated {
            background-color: #dbeafe;
            color: #1e40af;
        }
        .status-approved {
            background-color: #d1fae5;
            color: #047857;
        }
        .type-early {
            background-color: #fed7aa;
            color: #c2410c;
        }
        .type-normal {
            background-color: #d1fae5;
            color: #047857;
        }
        .type-overstay {
            background-color: #fecaca;
            color: #991b1b;
        }
        .footer {
            margin-top: 40px;
            padding-top: 20px;
            border-top: 2px solid #e5e7eb;
            text-align: center;
            color: #6b7280;
            font-size: 10px;
        }
        .signature-section {
            margin-top: 50px;
            display: table;
            width: 100%;
        }
        .signature-box {
            display: table-cell;
            width: 50%;
            padding: 10px;
        }
        .signature-line {
            border-top: 1px solid #000;
            margin-top: 50px;
            padding-top: 5px;
            text-align: center;
        }
    </style>
</head>
<body>
    <!-- Header -->
    <div class="header">
        <h1>FINAL SETTLEMENT STATEMENT</h1>
        <p><strong>Settlement Number:</strong> {{ $settlement->settlement_number }}</p>
        <p><strong>Date:</strong> {{ \Carbon\Carbon::parse($settlement->created_at)->format('F d, Y') }}</p>
    </div>

    <!-- Contract & Tenant Information -->
    <div class="section">
        <div class="section-title">CONTRACT & TENANT INFORMATION</div>
        <div class="info-grid">
            <div class="info-row">
                <div class="info-label">Contract Reference</div>
                <div class="info-value">{{ $settlement->contract_reference }}</div>
            </div>
            <div class="info-row">
                <div class="info-label">Tenant Name</div>
                <div class="info-value">{{ $settlement->tenant_name }}</div>
            </div>
            <div class="info-row">
                <div class="info-label">Property</div>
                <div class="info-value">{{ $settlement->property_name }}</div>
            </div>
            <div class="info-row">
                <div class="info-label">Unit Number</div>
                <div class="info-value">{{ $settlement->unit_number }}</div>
            </div>
            <div class="info-row">
                <div class="info-label">Lease Start Date</div>
                <div class="info-value">{{ \Carbon\Carbon::parse($settlement->lease_start_date)->format('M d, Y') }}</div>
            </div>
            <div class="info-row">
                <div class="info-label">Lease End Date</div>
                <div class="info-value">{{ \Carbon\Carbon::parse($settlement->lease_end_date)->format('M d, Y') }}</div>
            </div>
            <div class="info-row">
                <div class="info-label">Actual Move-Out Date</div>
                <div class="info-value">{{ \Carbon\Carbon::parse($settlement->actual_move_out_date)->format('M d, Y') }}</div>
            </div>
            <div class="info-row">
                <div class="info-label">Settlement Type</div>
                <div class="info-value">
                    <span class="status-badge type-{{ strtolower($settlement->settlement_type) }}">
                        {{ str_replace('_', ' ', $settlement->settlement_type) }}
                    </span>
                </div>
            </div>
            <div class="info-row">
                <div class="info-label">Days Occupied</div>
                <div class="info-value">{{ $settlement->days_occupied }} days</div>
            </div>
            @if($settlement->days_early > 0)
            <div class="info-row">
                <div class="info-label">Days Early</div>
                <div class="info-value" style="color: #f59e0b;">{{ $settlement->days_early }} days</div>
            </div>
            @endif
            @if($settlement->days_overstay > 0)
            <div class="info-row">
                <div class="info-label">Days Overstay</div>
                <div class="info-value" style="color: #ef4444;">{{ $settlement->days_overstay }} days</div>
            </div>
            @endif
        </div>
    </div>

    <!-- Rent Calculations -->
    <div class="section">
        <div class="section-title">RENT CALCULATIONS</div>
        <table class="financial-table">
            <thead>
                <tr>
                    <th>Description</th>
                    <th style="text-align: right;">Amount (AED)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Monthly Rent</td>
                    <td style="text-align: right;">{{ number_format($settlement->monthly_rent, 2) }}</td>
                </tr>
                <tr>
                    <td>Prorated Rent for {{ $settlement->days_occupied }} days</td>
                    <td style="text-align: right;">{{ number_format($settlement->prorated_rent, 2) }}</td>
                </tr>
                <tr>
                    <td>Rent Paid</td>
                    <td style="text-align: right;" class="amount-positive">{{ number_format($settlement->rent_paid, 2) }}</td>
                </tr>
                <tr style="background-color: #fef3c7;">
                    <td><strong>Rent Due</strong></td>
                    <td style="text-align: right;" class="amount-negative"><strong>{{ number_format($settlement->rent_due, 2) }}</strong></td>
                </tr>
                @if($settlement->prepaid_rent > 0)
                <tr style="background-color: #d1fae5;">
                    <td><strong>Prepaid Rent (Credit)</strong></td>
                    <td style="text-align: right;" class="amount-positive"><strong>{{ number_format($settlement->prepaid_rent, 2) }}</strong></td>
                </tr>
                @endif
            </tbody>
        </table>
    </div>

    <!-- Charges & Penalties -->
    @if($settlement->early_termination_penalty > 0 || $settlement->overstay_charges > 0)
    <div class="section">
        <div class="section-title">PENALTIES & ADDITIONAL CHARGES</div>
        <table class="financial-table">
            <thead>
                <tr>
                    <th>Description</th>
                    <th style="text-align: right;">Amount (AED)</th>
                </tr>
            </thead>
            <tbody>
                @if($settlement->early_termination_penalty > 0)
                <tr>
                    <td>Early Termination Penalty</td>
                    <td style="text-align: right;" class="amount-negative">{{ number_format($settlement->early_termination_penalty, 2) }}</td>
                </tr>
                @endif
                @if($settlement->overstay_charges > 0)
                <tr>
                    <td>Overstay Charges</td>
                    <td style="text-align: right;" class="amount-negative">{{ number_format($settlement->overstay_charges, 2) }}</td>
                </tr>
                @endif
            </tbody>
        </table>
    </div>
    @endif

    <!-- Security Deposit & Deductions -->
    <div class="section">
        <div class="section-title">SECURITY DEPOSIT & DEDUCTIONS</div>
        <table class="financial-table">
            <thead>
                <tr>
                    <th>Description</th>
                    <th style="text-align: right;">Amount (AED)</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Security Deposit Held</td>
                    <td style="text-align: right;">{{ number_format($settlement->security_deposit_held, 2) }}</td>
                </tr>
                @if($settlement->total_deductions > 0)
                <tr>
                    <td>Total Deductions</td>
                    <td style="text-align: right;" class="amount-negative">{{ number_format($settlement->total_deductions, 2) }}</td>
                </tr>
                @endif
                <tr style="background-color: #d1fae5;">
                    <td><strong>Security Deposit Refund</strong></td>
                    <td style="text-align: right;" class="amount-positive"><strong>{{ number_format($settlement->security_deposit_refund, 2) }}</strong></td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- Final Settlement -->
    <div class="total-section">
        <div class="total-label">NET SETTLEMENT AMOUNT</div>
        <div class="total-amount" style="color: {{ $settlement->net_amount > 0 ? '#ef4444' : ($settlement->net_amount < 0 ? '#10b981' : '#6b7280') }}">
            AED {{ number_format(abs($settlement->net_amount), 2) }}
        </div>
        <div class="total-label">
            @if($settlement->net_amount > 0)
                <strong style="color: #ef4444;">TENANT OWES THIS AMOUNT</strong>
            @elseif($settlement->net_amount < 0)
                <strong style="color: #10b981;">REFUND DUE TO TENANT</strong>
            @else
                <strong style="color: #6b7280;">SETTLEMENT IS BALANCED</strong>
            @endif
        </div>
        <div style="margin-top: 15px;">
            <span class="status-badge status-{{ strtolower($settlement->status) }}">
                {{ $settlement->status }}
            </span>
        </div>
    </div>

    <!-- Notes -->
    @if($settlement->deduction_notes || $settlement->other_charges_notes || $settlement->internal_notes)
    <div class="section">
        <div class="section-title">NOTES</div>
        @if($settlement->deduction_notes)
        <p><strong>Deduction Notes:</strong> {{ $settlement->deduction_notes }}</p>
        @endif
        @if($settlement->other_charges_notes)
        <p><strong>Other Charges Notes:</strong> {{ $settlement->other_charges_notes }}</p>
        @endif
        @if($settlement->internal_notes)
        <p><strong>Internal Notes:</strong> {{ $settlement->internal_notes }}</p>
        @endif
    </div>
    @endif

    <!-- Signatures -->
    <div class="signature-section">
        <div class="signature-box">
            <div class="signature-line">
                Property Manager Signature
                <br><small>Date: ________________</small>
            </div>
        </div>
        <div class="signature-box">
            <div class="signature-line">
                Tenant Signature
                <br><small>Date: ________________</small>
            </div>
        </div>
    </div>

    <!-- Footer -->
    <div class="footer">
        <p>This is a computer-generated document. Created on {{ \Carbon\Carbon::now()->format('F d, Y h:i A') }}</p>
        <p>© {{ \Carbon\Carbon::now()->year }} Property Management System. All rights reserved.</p>
    </div>
</body>
</html>

