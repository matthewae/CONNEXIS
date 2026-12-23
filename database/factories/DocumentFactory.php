<?php

namespace Database\Factories;

use App\Core\Documents\DocumentCategory;
use App\Core\Documents\DocumentConfidentiality;
use App\Core\Documents\DocumentFiles;
use App\Core\Documents\DocumentStatus;
use App\Core\Documents\Models\Document;
use App\Core\Projects\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    protected $model = Document::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'number' => fake()->unique()->bothify('###/DOK/??????/I/2026'),
            'title' => fake()->words(3, true),
            'category' => DocumentCategory::Letter,
            'confidentiality' => DocumentConfidentiality::ProjectTeam,
            'status' => DocumentStatus::Draft,
            'created_by' => User::factory(),
        ];
    }

    /**
     * Every document has at least one file.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Document $document): void {
            $path = "documents/test/{$document->id}.pdf";
            Storage::disk(DocumentFiles::DISK)->put($path, '%PDF-1.4 contoh');
            $document->versions()->create([
                'version' => 1, 'path' => $path, 'original_name' => 'berkas.pdf', 'mime_type' => 'application/pdf',
                'size' => 15, 'checksum' => hash('sha256', '%PDF-1.4 contoh'), 'uploaded_by' => $document->created_by,
            ]);
        });
    }

    public function confidential(DocumentConfidentiality $confidentiality): static
    {
        return $this->state(['confidentiality' => $confidentiality]);
    }
}
