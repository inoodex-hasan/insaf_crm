<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Student extends Model
{
    use HasFactory;

    protected $fillable = [
        'first_name',
        'last_name',
        'father_name',
        'passport_number',
        'passport_validity',
        'email',
        'phone',
        'whatsapp_username',
        'dob',
        'password',
        'plain_password',
        'sponsor_phone',
        'translation_documents',
        'current_stage',
        'current_status',
        'assigned_marketing_id',
        'assigned_consultant_id',
        'assigned_application_id',
        'mother_name',
        'address',
        'ssc_result',
        'hsc_result',
        'ielts_score',
        'country_id',
        'university_id',
        'course_id',
        'course_intake_id',
        'subject',
        'package_amount',
        'payment_status',
        'remarks',
        'notes',
        'created_by',
        'documents',
    ];

    protected $casts = [
        'dob' => 'date',
        'passport_validity' => 'date',
        'documents' => 'array',
        'translation_documents' => 'array',
        'package_amount' => 'decimal:2',
    ];

    protected $appends = ['full_name'];

    public function getFullNameAttribute()
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    public function country()
    {
        return $this->belongsTo(Country::class);
    }

    public function university()
    {
        return $this->belongsTo(University::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function intake()
    {
        return $this->belongsTo(CourseIntake::class, 'course_intake_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function marketingAssignee()
    {
        return $this->belongsTo(User::class, 'assigned_marketing_id');
    }

    public function consultantAssignee()
    {
        return $this->belongsTo(User::class, 'assigned_consultant_id');
    }

    public function applicationAssignee()
    {
        return $this->belongsTo(User::class, 'assigned_application_id');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function applications()
    {
        return $this->hasMany(Application::class);
    }

    public function partnerCommissions()
    {
        return $this->hasMany(PartnerCommission::class);
    }

    public function getTotalPaidAmountAttribute(): float
    {
        return (float) ($this->relationLoaded('payments') 
            ? $this->payments->sum('amount') 
            : $this->payments()->sum('amount'));
    }

    public function getDueBalanceAttribute(): float
    {
        $package = (float) ($this->package_amount ?? 0);
        return max(0, $package - $this->total_paid_amount);
    }

    public function getCalculatedPaymentStatusAttribute(): string
    {
        if (!empty($this->payment_status)) {
            return $this->payment_status;
        }

        $package = (float) ($this->package_amount ?? 0);
        if ($package <= 0) {
            return 'no_package';
        }

        $paid = $this->total_paid_amount;
        if ($paid >= $package) {
            return 'paid';
        }

        if ($paid > 0) {
            return 'partial';
        }

        return 'unpaid';
    }

    public static function getRemarksForCountry(?string $countryName, ?int $countryId = null): array
    {
        return CountryRemark::getRemarksForCountry($countryId, $countryName);
    }

    public function getAvailableRemarksAttribute(): array
    {
        return CountryRemark::getRemarksForCountry($this->country_id, $this->country?->name);
    }

    public function activities()
    {
        return $this->hasMany(StudentActivity::class)->latest();
    }

    public function costings()
    {
        return $this->hasMany(StudentCosting::class)->latest();
    }

    public function latestCosting()
    {
        return $this->hasOne(StudentCosting::class)->latestOfMany();
    }

    public function setWhatsappUsernameAttribute($value): void
    {
        $clean = ltrim(trim((string) $value), '@');
        $this->attributes['whatsapp_username'] = $clean !== '' ? $clean : null;
    }

    public function getWhatsappUrlAttribute(): ?string
    {
        if (!empty($this->whatsapp_username)) {
            return 'https://wa.me/' . rawurlencode(ltrim(trim($this->whatsapp_username), '@'));
        }

        $cleanPhone = preg_replace('/[^0-9]/', '', (string) ($this->phone ?? ''));
        if ($cleanPhone === '') {
            return null;
        }

        if (str_starts_with($cleanPhone, '01') && strlen($cleanPhone) === 11) {
            $cleanPhone = '88' . $cleanPhone;
        }

        return 'https://wa.me/' . $cleanPhone;
    }

    public function logActivity(string $type, string $title, ?string $description = null, array $properties = []): StudentActivity
    {
        return StudentActivity::log($this->id, $type, $title, $description, $properties);
    }
}
