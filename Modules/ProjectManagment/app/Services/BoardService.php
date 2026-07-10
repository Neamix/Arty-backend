<?php

namespace Modules\ProjectManagment\Services;

use DateTimeImmutable;
use Modules\ProjectManagment\Repositories\LeadRepository;
use Modules\ProjectManagment\Repositories\ProjectRepository;

class BoardService
{
    public function __construct(
        private ProjectRepository $projectRepository,
        private LeadRepository $leadRepository,
        private LeadCacheService $leadCache,
        private FormService $formService,
        private FormCacheService $formCache,
    ) {}

    public function sheet(int $projectId): array
    {
        $project = $this->projectRepository->find($projectId);
        $this->formService->findOrCreate($project->id);

        $form = $this->formCache->get($project->id);
        $leads = $this->leadRepository->filter(filters: [
            'project_id' => $project->id,
        ], perPage: 40);

        return [
            'mode' => 'sheet',
            'form' => $form,
            'headers' => collect($form['fields'])->map(fn (array $field) => [
                'field_id' => $field['id'],
                'label' => $field['label'],
                'type' => $field['type'],
            ])->values()->all(),
            'leads' => $this->leadCache->page($leads),
            'has_more' => $leads->hasMorePages(),
        ];
    }

    public function calendar(int $projectId, ?string $targetWeek): array
    {
        $project = $this->projectRepository->find($projectId);
        $this->formService->findOrCreate($project->id);

        $form = $this->formCache->get($project->id);
        $targetDate = new DateTimeImmutable($targetWeek ?? 'now');
        $weekStart = $targetDate->modify('monday this week')->setTime(0, 0);
        $weekEnd = $weekStart->modify('sunday this week')->setTime(23, 59, 59);
        $leads = $this->leadRepository->filter(filters: [
            'project_id' => $project->id,
            'due_from' => $weekStart,
            'due_to' => $weekEnd,
            'sort' => 'due_date',
        ], perPage: 40);

        return [
            'mode' => 'calendar',
            'form' => $form,
            'week' => [
                'starts_at' => $weekStart->format('Y-m-d'),
                'ends_at' => $weekEnd->format('Y-m-d'),
            ],
            'leads' => $this->leadCache->page($leads),
            'has_more' => $leads->hasMorePages(),
        ];
    }
}
