<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

// "role" is deliberately not fillable: public sign-up can only ever create students.
#[Fillable(['name', 'first_name', 'last_name', 'username', 'email', 'password', 'locale', 'companion_name', 'companion_pet'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function profile()
    {
        return $this->hasOne(StudentProfile::class)->withDefault();
    }

    public function record()
    {
        return $this->hasOne(AcademicRecord::class)->withDefault();
    }

    public function savedMajors()
    {
        return $this->belongsToMany(Major::class, 'saved_majors')->withPivot('created_at');
    }

    public function admissionResults()
    {
        return $this->hasMany(AdmissionResult::class)->latest('id');
    }

    public function questionnaireResults()
    {
        return $this->hasMany(QuestionnaireResult::class)->latest('id');
    }

    public function chats()
    {
        return $this->hasMany(Chat::class)->latest('updated_at');
    }

    public function documents()
    {
        return $this->hasMany(Document::class)->latest('id');
    }

    public function recommendations()
    {
        return $this->hasMany(Recommendation::class)->latest('id');
    }
}
