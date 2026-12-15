<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private const OLD_TYPES = ['text', 'textarea', 'select', 'multiselect', 'checkbox', 'radio', 'file'];

    /** @var list<string> */
    private const NEW_TYPES = ['text', 'textarea', 'select', 'checkbox', 'radio', 'file'];

    /**
     * Run the migrations.
     *
     * Removes the never-implemented 'multiselect' question type from the
     * anamnesis_questions.question_type enum (see proposal.md). Aborts
     * instead of silently truncating/rejecting rows if the "no multiselect
     * rows exist" assumption does not hold on this database.
     */
    public function up(): void
    {
        $this->abortIfMultiselectRowsExist();

        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $this->recreateTableSqlite(self::NEW_TYPES);

            return;
        }

        if ($driver === 'pgsql') {
            $prefix = DB::getTablePrefix();
            DB::statement("ALTER TABLE \"{$prefix}anamnesis_questions\" DROP CONSTRAINT IF EXISTS {$prefix}anamnesis_questions_question_type_check");
            DB::statement("ALTER TABLE \"{$prefix}anamnesis_questions\" ADD CONSTRAINT {$prefix}anamnesis_questions_question_type_check CHECK (question_type IN ('text','textarea','select','checkbox','radio','file'))");

            return;
        }

        // MySQL / MariaDB
        $prefix = DB::getTablePrefix();
        DB::statement(
            "ALTER TABLE `{$prefix}anamnesis_questions` MODIFY COLUMN question_type
             ENUM('text','textarea','select','checkbox','radio','file') NOT NULL"
        );
    }

    /**
     * Reverse the migrations.
     *
     * Adds 'multiselect' back to the enum. No row data is rewritten: the
     * removal in up() never rewrites existing rows either (it aborts
     * instead), so there is nothing to roll back at the data level.
     */
    public function down(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'sqlite') {
            $this->recreateTableSqlite(self::OLD_TYPES);

            return;
        }

        if ($driver === 'pgsql') {
            $prefix = DB::getTablePrefix();
            DB::statement("ALTER TABLE \"{$prefix}anamnesis_questions\" DROP CONSTRAINT IF EXISTS {$prefix}anamnesis_questions_question_type_check");
            DB::statement("ALTER TABLE \"{$prefix}anamnesis_questions\" ADD CONSTRAINT {$prefix}anamnesis_questions_question_type_check CHECK (question_type IN ('text','textarea','select','multiselect','checkbox','radio','file'))");

            return;
        }

        // MySQL / MariaDB
        $prefix = DB::getTablePrefix();
        DB::statement(
            "ALTER TABLE `{$prefix}anamnesis_questions` MODIFY COLUMN question_type
             ENUM('text','textarea','select','multiselect','checkbox','radio','file') NOT NULL"
        );
    }

    /**
     * Guard against the user-confirmed "no multiselect rows exist" assumption
     * being wrong: abort the migration with a clear error instead of letting
     * the subsequent schema change truncate/reject such rows silently (e.g.
     * MySQL with a non-strict sql_mode would otherwise truncate the value to
     * an empty string, see design.md Entscheidung 3).
     */
    private function abortIfMultiselectRowsExist(): void
    {
        $count = DB::table('anamnesis_questions')->where('question_type', 'multiselect')->count();

        if ($count > 0) {
            throw new RuntimeException(
                "Migration aborted: {$count} anamnesis_questions row(s) still use question_type='multiselect'. ".
                'The removal of this enum value assumes no such rows exist (see proposal.md). '.
                'Resolve these rows manually (e.g. convert to checkbox) before re-running this migration.'
            );
        }
    }

    /**
     * SQLite does not support ALTER COLUMN / CHECK constraint changes on an
     * existing enum-backed column — recreate the table instead.
     *
     * @param  list<string>  $questionTypes
     */
    private function recreateTableSqlite(array $questionTypes): void
    {
        DB::statement('PRAGMA foreign_keys = OFF');

        $prefix = DB::getTablePrefix();

        Schema::create('anamnesis_questions_new', function (Blueprint $table) use ($questionTypes) {
            $table->id();
            $table->foreignId('template_id')->constrained('anamnesis_templates')->onDelete('cascade');
            $table->text('question_text');
            $table->enum('question_type', $questionTypes);
            $table->json('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->integer('order')->default(0);
            $table->timestamps();
        });

        DB::statement("INSERT INTO \"{$prefix}anamnesis_questions_new\" SELECT * FROM \"{$prefix}anamnesis_questions\"");

        Schema::drop('anamnesis_questions');
        Schema::rename('anamnesis_questions_new', 'anamnesis_questions');

        Schema::table('anamnesis_questions', function (Blueprint $table) {
            $table->index('template_id');
            $table->index('order');
        });

        DB::statement('PRAGMA foreign_keys = ON');
    }
};
