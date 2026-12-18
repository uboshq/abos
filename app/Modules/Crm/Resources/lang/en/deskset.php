<?php

declare(strict_types=1);

return [
    'title' => 'Complaint desk setup',
    'note' => 'Who takes complaints, how many at once, which kinds, and how fast they must be answered',
    'saved' => 'Saved',
    'members' => 'People on the desk',
    'person' => 'Person',
    'skills' => 'Kinds they take (skills)',
    'skills_help' => 'Write the complaint kinds this person handles, separated by commas — the same words as the "Category" on a complaint. A complaint of that kind goes to these people first. Leave empty to take any kind.',
    'kinds_seen' => 'Kinds used so far:',
    'any_kind' => 'Any kind',
    'open_now' => 'Open now',
    'capacity' => 'At most at once',
    'lead' => 'Team lead',
    'no_lead' => 'Nobody',
    'state' => 'State',
    'on' => 'Takes complaints',
    'off' => 'Stopped',
    'no_members' => 'Nobody is on the desk yet — complaints wait until someone gives them out by hand.',
    'member_form' => 'Add a person, or change one',
    'takes_tickets' => 'Takes complaints now',
    'rules' => 'Rules',
    'skill_wait_minutes' => 'Minutes to wait for a skilled person when all of them are full (0 = do not wait)',
    'warn_percent' => 'Warn the holder when this % of the answer time has passed (0 = never)',
    'supervisor' => 'Supervisor (told when a complaint is late)',
    'hours' => 'Hours by priority',
    'first_hours' => 'First answer within (hours)',
    'resolve_hours' => 'Solved within (hours)',
    'hours_wrong' => 'The first answer cannot be due after the solution.',
];
