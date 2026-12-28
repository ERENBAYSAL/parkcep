<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\BusinessStatus;
use App\Enums\CompanyType;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\User;
use App\Services\AccountMailer;
use App\Support\Provinces;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Firmanın web üzerinden kendi yaptığı kayıt başvurusu. İşletme "onay bekliyor" durumunda açılır;
 * platform yöneticisi onaylayana kadar yönetici hesabıyla giriş yapılamaz (AccountGate).
 */
class RegisterBusinessController extends Controller
{
    public function __invoke(Request $request, AccountMailer $mailer): JsonResponse
    {
        // Boşluk, tire ve parantezle yazılmış numaralar da kabul edilir.
        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
            'tax_number' => preg_replace('/[\s.-]+/', '', (string) $request->input('tax_number')),
            'phone' => preg_replace('/[\s().-]+/', '', (string) $request->input('phone')),
        ]);

        $type = CompanyType::tryFrom((string) $request->input('company_type')) ?? CompanyType::Limited;

        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'company_type' => ['required', Rule::enum(CompanyType::class)],
            'tax_office' => ['required', 'string', 'min:2', 'max:100'],
            'tax_number' => [
                'required',
                'regex:'.$type->taxNumberPattern(),
                Rule::unique('businesses', 'tax_number')->whereNot('status', BusinessStatus::Rejected->value),
            ],
            'phone' => ['required', 'regex:/^(\+90|0)?[2-58]\d{9}$/'],
            'email' => ['required', 'string', 'email', 'max:190', 'unique:users,email'],
            'city' => ['required', Rule::in(Provinces::ALL)],
            'district' => ['required', 'string', 'min:2', 'max:60'],
            'address' => ['required', 'string', 'min:10', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [
            'name.required' => 'İşletme veya firma adını girin.',
            'name.min' => 'İşletme veya firma adı en az 3 karakter olmalı.',
            'company_type.required' => 'Şirket türünü seçin.',
            'tax_office.required' => 'Vergi dairesini girin.',
            'tax_number.required' => 'Vergi numarasını girin.',
            'tax_number.regex' => $type === CompanyType::Sole
                ? 'Vergi numarası 10, T.C. kimlik numarası 11 haneli olmalı.'
                : 'Vergi numarası 10 haneli olmalı.',
            'tax_number.unique' => 'Bu vergi numarasıyla daha önce başvuru yapılmış.',
            'phone.required' => 'Firma telefonunu girin.',
            'phone.regex' => 'Geçerli bir telefon numarası girin (örnek: 0212 000 00 00).',
            'email.required' => 'Kurumsal e-posta adresini girin.',
            'email.unique' => 'Bu e-posta adresi başka bir hesapta kullanılıyor.',
            'city.required' => 'İl seçin.',
            'district.required' => 'İlçeyi girin.',
            'address.required' => 'Açık adresi girin.',
            'address.min' => 'Açık adresi mahalle, sokak ve numarayla yazın.',
        ]);

        $admin = DB::transaction(function () use ($data) {
            $business = new Business;
            $business->forceFill([
                'name' => trim($data['name']),
                'slug' => Business::uniqueSlug($data['name']),
                'status' => BusinessStatus::Pending,
                ...collect($data)->only([
                    'company_type', 'tax_office', 'tax_number', 'phone', 'email', 'city', 'district', 'address',
                ])->all(),
            ])->save();

            $admin = new User(['name' => $business->name, 'email' => $data['email'], 'password' => $data['password']]);

            // Rol ve işletme istekten ASLA alınmaz.
            $admin->forceFill([
                'role' => UserRole::BusinessAdmin,
                'business_id' => $business->id,
                'is_active' => true,
                // Parola başvuruda belirlendi; ayrıca aktivasyon kodu gerekmez. Girişi işletmenin durumu engeller.
                'activated_at' => now(),
            ])->save();

            AuditLog::record('business.registered', $business, ['admin_user_id' => $admin->id], $business->id, $admin);

            return $admin;
        });

        $mailer->sendVerification($admin);

        return response()->json(['message' => 'Başvurunuz alındı. İnceleme tamamlanınca e-posta ile bilgilendirileceksiniz.'], 201);
    }
}
