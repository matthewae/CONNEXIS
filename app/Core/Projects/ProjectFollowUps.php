<?php

namespace App\Core\Projects;

use App\Core\Projects\Models\Project;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds project data that someone still has to complete.
 */
final class ProjectFollowUps
{
    /**
     * @param  Collection<int, Project>  $projects
     * @return list<array{project: Project, title: string, detail: string, action: string, route: string}>
     */
    public function for(Collection $projects): array
    {
        $staffed = Project::query()->whereKey($projects->modelKeys())->has('members')->pluck('id')->flip();
        $items = [];

        foreach ($projects as $project) {
            if (! $staffed->has($project->id)) {
                $items[] = $this->item($project, 'Belum ada karyawan', 'Tugaskan karyawan agar mereka bisa membuka proyek ini.', 'Tugaskan karyawan', 'projects.show');
            }

            if ($project->ends_on === null) {
                $items[] = $this->item($project, 'Tanggal selesai belum diisi', 'Dibutuhkan untuk memantau jadwal.', 'Isi tanggal', 'projects.edit');
            } elseif ($project->ends_on->lt(today())) {
                $items[] = $this->item($project, 'Melewati tanggal selesai', 'Seharusnya selesai '.$project->ends_on->translatedFormat('j F Y').'.', 'Perbarui proyek', 'projects.edit');
            }
        }

        return $items;
    }

    /**
     * @return array{project: Project, title: string, detail: string, action: string, route: string}
     */
    private function item(Project $project, string $title, string $detail, string $action, string $route): array
    {
        return ['project' => $project, 'title' => $title, 'detail' => $detail, 'action' => $action, 'route' => $route];
    }
}
