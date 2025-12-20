<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ContractTermsController extends Controller
{
    /**
     * Get standard contract terms and conditions
     * 
     * @return JsonResponse
     */
    public function index(): JsonResponse
    {
        // Standard contract terms and conditions
        // These can be moved to database or config file for easier management
        $terms = [
            [
                'id' => 1,
                'order' => 1,
                'title' => 'TERM',
                'title_ar' => 'المدة',
                'content' => 'The term of this Lease shall be for the period specified above, commencing on the Start Date and ending on the End Date.',
                'content_ar' => 'مدة هذا العقد تكون للفترة المحددة أعلاه، تبدأ في تاريخ البدء وتنتهي في تاريخ الانتهاء.',
            ],
            [
                'id' => 2,
                'order' => 2,
                'title' => 'RENT',
                'title_ar' => 'الإيجار',
                'content' => 'The Tenant agrees to pay the rent in the installments as specified in the payment schedule. All payments shall be made without demand, deduction, or offset.',
                'content_ar' => 'يوافق المستأجر على دفع الإيجار على الأقساط المحددة في جدول الدفع. يجب سداد جميع المدفوعات دون طلب أو خصم أو مقاصة.',
            ],
            [
                'id' => 3,
                'order' => 3,
                'title' => 'SECURITY DEPOSIT',
                'title_ar' => 'التأمين',
                'content' => 'The Security Deposit shall be held by the Landlord as security for the Tenant\'s performance of all obligations under this Lease. The Security Deposit shall be returned to the Tenant within 30 days after the termination of this Lease, less any deductions for damages, unpaid rent, or other charges.',
                'content_ar' => 'يحتفظ المالك بالتأمين كضمان لأداء المستأجر لجميع الالتزامات بموجب هذا العقد. يتم إرجاع التأمين إلى المستأجر في غضون 30 يومًا بعد إنهاء هذا العقد، مطروحًا منه أي خصومات للأضرار أو الإيجار غير المدفوع أو الرسوم الأخرى.',
            ],
            [
                'id' => 4,
                'order' => 4,
                'title' => 'USE OF PREMISES',
                'title_ar' => 'استخدام المبنى',
                'content' => 'The Premises shall be used solely for residential purposes and shall be occupied only by the Tenant and the Tenant\'s immediate family.',
                'content_ar' => 'يستخدم المبنى فقط للأغراض السكنية ويشغله المستأجر وعائلته المباشرة فقط.',
            ],
            [
                'id' => 5,
                'order' => 5,
                'title' => 'MAINTENANCE AND REPAIRS',
                'title_ar' => 'الصيانة والإصلاحات',
                'content' => 'The Landlord shall maintain the Premises in good repair and working order. The Tenant shall be responsible for minor repairs and maintenance.',
                'content_ar' => 'يحافظ المالك على المبنى في حالة جيدة وصالحة للعمل. يكون المستأجر مسؤولاً عن الإصلاحات والصيانة البسيطة.',
            ],
            [
                'id' => 6,
                'order' => 6,
                'title' => 'UTILITIES',
                'title_ar' => 'المرافق',
                'content' => 'The Tenant shall be responsible for all utility charges including electricity, water, gas, and other services.',
                'content_ar' => 'يكون المستأجر مسؤولاً عن جميع رسوم المرافق بما في ذلك الكهرباء والماء والغاز والخدمات الأخرى.',
            ],
            [
                'id' => 7,
                'order' => 7,
                'title' => 'TERMINATION',
                'title_ar' => 'الإنهاء',
                'content' => 'Either party may terminate this Lease by giving written notice to the other party at least 60 days before the intended termination date.',
                'content_ar' => 'يجوز لأي من الطرفين إنهاء هذا العقد بإعطاء إشعار كتابي للطرف الآخر قبل 60 يومًا على الأقل من تاريخ الإنهاء المقصود.',
            ],
            [
                'id' => 8,
                'order' => 8,
                'title' => 'DEFAULT',
                'title_ar' => 'التقصير',
                'content' => 'If the Tenant fails to pay rent or breaches any other term of this Lease, the Landlord may terminate this Lease and take possession of the Premises.',
                'content_ar' => 'إذا فشل المستأجر في دفع الإيجار أو خرق أي شرط آخر من شروط هذا العقد، يجوز للمالك إنهاء هذا العقد والاستيلاء على المبنى.',
            ],
            [
                'id' => 9,
                'order' => 9,
                'title' => 'GOVERNING LAW',
                'title_ar' => 'القانون الحاكم',
                'content' => 'This Lease shall be governed by and construed in accordance with the laws of the United Arab Emirates.',
                'content_ar' => 'يخضع هذا العقد ويفسر وفقًا لقوانين دولة الإمارات العربية المتحدة.',
            ],
            [
                'id' => 10,
                'order' => 10,
                'title' => 'ENTIRE AGREEMENT',
                'title_ar' => 'الاتفاق الكامل',
                'content' => 'This Lease constitutes the entire agreement between the parties and supersedes all prior agreements and understandings.',
                'content_ar' => 'يشكل هذا العقد الاتفاق الكامل بين الطرفين ويحل محل جميع الاتفاقات والتفاهمات السابقة.',
            ],
        ];

        return response()->json([
            'success' => true,
            'data' => $terms,
            'message' => 'Contract terms retrieved successfully'
        ]);
    }
}
