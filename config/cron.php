<?php

return [
    // Finished runs (and their output) older than this are deleted daily by `model:prune`.
    'run_retention_days' => (int) env('RUN_RETENTION_DAYS', 30),
];
