<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderAppointment extends Model
{
    protected $table = 'provider_appointments';

    public const STATUS_UPCOMING  = 'upcoming';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'service_provider_id',
        'title',
        'customer_name',
        'customer_phone',
        'location',
        'appointment_at',
        'notes',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'appointment_at' => 'datetime',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'service_provider_id');
    }

    public function isUpcoming(): bool
    {
        return $this->status === self::STATUS_UPCOMING;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /**
     * True when the appointment is upcoming and falls within the next 48 hours.
     */
    public function isWithin48Hours(): bool
    {
        if (! $this->isUpcoming() || ! $this->appointment_at) {
            return false;
        }

        $now = now();
        return $this->appointment_at->greaterThanOrEqualTo($now)
            && $this->appointment_at->lessThanOrEqualTo($now->copy()->addHours(48));
    }

    /**
     * True when the appointment is within the next 6 hours (urgent visual highlight).
     */
    public function isUrgent(): bool
    {
        if (! $this->isUpcoming() || ! $this->appointment_at) {
            return false;
        }

        $now = now();
        return $this->appointment_at->greaterThanOrEqualTo($now)
            && $this->appointment_at->lessThanOrEqualTo($now->copy()->addHours(6));
    }

    public function isOverdue(): bool
    {
        return $this->isUpcoming() && $this->appointment_at && $this->appointment_at->isPast();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_COMPLETED => 'مكتمل',
            self::STATUS_CANCELLED => 'ملغي',
            default                => $this->isOverdue() ? 'فات موعده' : 'قادم',
        };
    }

    public function formattedDateTime(): string
    {
        if (! $this->appointment_at) {
            return '—';
        }

        $period = $this->appointment_at->format('A') === 'AM' ? 'ص' : 'م';
        return $this->appointment_at->format('Y/m/d') . ' — ' . $this->appointment_at->format('h:i') . ' ' . $period;
    }

    public function remainingLabel(): string
    {
        if (! $this->appointment_at) {
            return '';
        }

        $now = now();
        if ($this->appointment_at->isPast()) {
            return 'فات الموعد';
        }

        $totalMinutes = (int) $now->diffInMinutes($this->appointment_at);
        if ($totalMinutes < 60) {
            return $totalMinutes <= 1 ? 'الآن' : "متبقي {$totalMinutes} دقيقة";
        }

        $hours = intdiv($totalMinutes, 60);
        $mins  = $totalMinutes % 60;

        if ($hours < 24) {
            if ($hours === 1) {
                return $mins > 0 ? "متبقي ساعة و {$mins} دقيقة" : 'متبقي ساعة واحدة';
            }
            if ($hours === 2) {
                return $mins > 0 ? "متبقي ساعتان و {$mins} دقيقة" : 'متبقي ساعتان';
            }
            return $hours <= 10 ? "متبقي {$hours} ساعات" : "متبقي {$hours} ساعة";
        }

        $days = intdiv($hours, 24);
        $remHours = $hours % 24;

        if ($days === 1) {
            if ($remHours === 0) {
                return 'متبقي يوم واحد (24 ساعة)';
            }
            return $remHours <= 10 ? "متبقي يوم و {$remHours} ساعات" : "متبقي يوم و {$remHours} ساعة";
        }
        if ($days === 2) {
            return $remHours > 0 ? "متبقي يومان و {$remHours} ساعة" : 'متبقي يومان (48 ساعة)';
        }

        return $days <= 10 ? "متبقي {$days} أيام" : "متبقي {$days} يوماً";
    }
}
