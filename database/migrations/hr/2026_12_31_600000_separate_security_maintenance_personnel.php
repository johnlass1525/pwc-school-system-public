<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERSONNEL = 'security_maintenance_personnel';

    private const HISTORY = 'legacy_security_maintenance_punches';

    private const AUDIT_EMPLOYEE = 'App\\Modules\\HR\\Models\\Employee';

    private const AUDIT_PERSONNEL = 'App\\Modules\\HR\\Models\\SecurityMaintenancePerson';

    private const PROFILE_FIELDS = [
        'id', 'legacy_guard_id', 'first_name', 'middle_name', 'last_name', 'suffix', 'sex', 'birthdate',
        'date_hired', 'date_separated', 'address', 'contact_no', 'email', 'photo_path',
        'emergency_contact_name', 'emergency_contact_no', 'created_at', 'updated_at', 'deleted_at',
    ];

    public function up(): void
    {
        $people = DB::table('employees')->whereNotNull('security_maintenance_type');
        $this->checkOtherEmployeeRecords($people);

        if (! Schema::hasTable(self::PERSONNEL)) {
            Schema::create(self::PERSONNEL, function (Blueprint $table): void {
                $table->id();
                $table->string('personnel_no', 20)->unique();
                $table->string('legacy_guard_id', 20)->nullable()->unique();
                $table->string('designation', 20)->index();
                $table->string('first_name', 100);
                $table->string('middle_name', 100)->nullable();
                $table->string('last_name', 100);
                $table->string('suffix', 10)->nullable();
                $table->string('sex', 10);
                $table->date('birthdate')->nullable();
                $table->date('date_hired');
                $table->date('date_separated')->nullable();
                $table->string('address')->nullable();
                $table->string('contact_no', 30)->nullable();
                $table->string('email')->nullable();
                $table->string('photo_path')->nullable();
                $table->string('emergency_contact_name')->nullable();
                $table->string('emergency_contact_no', 30)->nullable();
                $table->boolean('is_active')->default(true);
                $table->longText('archived_profile')->nullable();
                $table->softDeletes();
                $table->timestamps();
            });
        }

        if (! Schema::hasColumn('biometric_enrollments', 'security_maintenance_id')) {
            if (DB::getDriverName() === 'sqlite') {
                DB::statement('ALTER TABLE biometric_enrollments ADD COLUMN security_maintenance_id INTEGER REFERENCES security_maintenance_personnel(id) ON DELETE CASCADE');
                Schema::table('biometric_enrollments', fn (Blueprint $table) => $table->unique('security_maintenance_id'));
            } else {
                Schema::table('biometric_enrollments', function (Blueprint $table): void {
                    $table->foreignId('security_maintenance_id')->nullable()->unique()->constrained(self::PERSONNEL)->cascadeOnDelete();
                });
            }
        }
        if (! Schema::hasColumn(self::HISTORY, 'security_maintenance_id')) {
            Schema::table(self::HISTORY, function (Blueprint $table): void {
                $table->unsignedBigInteger('employee_id')->nullable()->change();
                $table->unsignedBigInteger('security_maintenance_id')->nullable();
            });
        }
        if (! collect(Schema::getForeignKeys(self::HISTORY))->contains(fn (array $key): bool => $key['columns'] === ['security_maintenance_id'])) {
            Schema::table(self::HISTORY, function (Blueprint $table): void {
                $table->foreign('security_maintenance_id', 'security_maintenance_history_person_fk')
                    ->references('id')->on(self::PERSONNEL)->restrictOnDelete();
            });
        }
        if (! Schema::hasIndex(self::HISTORY, 'security_maintenance_history_person_time')) {
            Schema::table(self::HISTORY, function (Blueprint $table): void {
                $table->index(['security_maintenance_id', 'punched_at'], 'security_maintenance_history_person_time');
            });
        }

        DB::transaction(function () use ($people): void {
            foreach ($people->lockForUpdate()->get() as $person) {
                $profile = (array) $person;
                DB::table(self::PERSONNEL)->insert([
                    ...Arr::only($profile, self::PROFILE_FIELDS),
                    'personnel_no' => $person->employee_no,
                    'designation' => $person->security_maintenance_type,
                    'is_active' => in_array($person->employment_status, ['probationary', 'regular', 'contractual', 'part_time', 'consultant'], true),
                    'archived_profile' => Crypt::encryptString(json_encode($profile, JSON_THROW_ON_ERROR)),
                ]);
                $this->moveRelations($person->id, forward: true);
            }

            if (DB::table(self::HISTORY)->whereNull('security_maintenance_id')->exists()) {
                throw new RuntimeException('Legacy DTR records have no security or maintenance owner.');
            }

            // The source rows are still recoverable from their verified encrypted copies on rollback.
            if ((clone $people)->count() !== DB::table(self::PERSONNEL)->whereNotNull('archived_profile')->count()) {
                throw new RuntimeException('Transferred personnel count does not match the source.');
            }
            $people->delete();
        });
    }

    private function checkOtherEmployeeRecords(Builder $people): void
    {
        if (! $people->exists()) {
            return;
        }

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            foreach (Schema::getForeignKeys($table) as $key) {
                if ($key['foreign_table'] !== 'employees' || $key['foreign_columns'] !== ['id']) {
                    continue;
                }

                $column = $key['columns'][0];
                if ($column === 'employee_id' && in_array($table, ['biometric_enrollments', self::HISTORY], true)) {
                    continue;
                }

                if (DB::table($table)->whereIn($column, (clone $people)->select('id'))->exists()) {
                    throw new RuntimeException("Linked records in {$table}.{$column} must be preserved before transferring personnel.");
                }
            }
        }
    }

    private function moveRelations(int $id, bool $forward): void
    {
        $source = $forward ? 'employee_id' : 'security_maintenance_id';
        $target = $forward ? 'security_maintenance_id' : 'employee_id';
        foreach (['biometric_enrollments', self::HISTORY] as $table) {
            DB::table($table)->where($source, $id)->update([$source => null, $target => $id]);
        }

        DB::table('audits')->where('auditable_type', $forward ? self::AUDIT_EMPLOYEE : self::AUDIT_PERSONNEL)
            ->where('auditable_id', $id)
            ->update(['auditable_type' => $forward ? self::AUDIT_PERSONNEL : self::AUDIT_EMPLOYEE]);
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            $people = DB::table(self::PERSONNEL)->lockForUpdate()->get();
            if ($people->contains(fn (object $person): bool => $person->archived_profile === null)) {
                throw new RuntimeException('Rolling back would discard new security or maintenance personnel.');
            }

            foreach ($people as $person) {
                $original = json_decode(Crypt::decryptString($person->archived_profile), true, flags: JSON_THROW_ON_ERROR);
                $profile = Arr::only((array) $person, self::PROFILE_FIELDS);
                DB::table('employees')->insert([
                    ...$original, ...$profile,
                    'employee_no' => $person->personnel_no,
                    'security_maintenance_type' => $person->designation,
                ]);
                $this->moveRelations($person->id, forward: false);
            }
        });

        Schema::table(self::HISTORY, function (Blueprint $table): void {
            $table->dropForeign(DB::getDriverName() === 'sqlite' ? ['security_maintenance_id'] : 'security_maintenance_history_person_fk');
            $table->dropIndex('security_maintenance_history_person_time');
            $table->dropColumn('security_maintenance_id');
            $table->unsignedBigInteger('employee_id')->nullable(false)->change();
        });
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('biometric_enrollments', fn (Blueprint $table) => $table->dropForeign(['security_maintenance_id']));
        }
        Schema::table('biometric_enrollments', fn (Blueprint $table) => $table->dropUnique(['security_maintenance_id']));
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE biometric_enrollments DROP COLUMN security_maintenance_id');
        } else {
            Schema::table('biometric_enrollments', fn (Blueprint $table) => $table->dropColumn('security_maintenance_id'));
        }
        Schema::dropIfExists(self::PERSONNEL);
    }
};
