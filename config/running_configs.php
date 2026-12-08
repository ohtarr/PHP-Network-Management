<?php

return [
    // Relative to base_path().
    'repo_path'       => env('RUNNING_CONFIGS_REPO_PATH', 'storage/git-repos/running-configs'),
    'remote_url'      => env('RUNNING_CONFIGS_REMOTE_URL'),
    'gitlab_username' => env('GITLAB_USERNAME'),
    'gitlab_token'    => env('GITLAB_TOKEN'),
];
