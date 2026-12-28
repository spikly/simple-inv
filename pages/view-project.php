<?php

$projectId = queryId('project_id');
$project = fetchProject($projectId);

$view = [
    'project'        => $project,
    'projectId'      => $projectId,
    'addAssemblyUrl' => 'index.php?page=add-assembly&project_id=' . $projectId,
    'assemblies'     => [],
    'assemblySlice'  => [],
    'summary'        => [],
    'attributeTotals' => [],
    'assemblyTotals'  => [],
];

if ($project) {
    $view['assemblySlice'] = paginate(countProjectAssemblies($projectId));
    $view['assemblies'] = fetchProjectAssemblies($projectId, $view['assemblySlice']);
    $view['summary'] = getProjectSummary($projectId);
    $view['attributeTotals'] = fetchProjectAttributeTotals($projectId);
    $view['assemblyTotals'] = fetchProjectAttributeTotals($projectId, true);
}

template('page/view-project', $view);
