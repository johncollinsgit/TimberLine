<?php

return [
    'enabled' => (bool) env('WATERSHED_ENABLED', false),
    'tenant_slug' => 'wren-family-soccer',
    'origin' => 'https://watershedfellowship.com',
    'spring_2027_standard_cents' => env('WATERSHED_SPRING_2027_STANDARD_CENTS'),
    'spring_2027_returning_cents' => env('WATERSHED_SPRING_2027_RETURNING_CENTS'),
    'bridge_secret' => env('WATERSHED_BRIDGE_SECRET'),
    'permission_text' => 'For ALL youth activities, we expect each participant to conform to these rules of conduct:
No possession or use of alcohol, drugs, or tobacco
No fighting, weapons, fireworks, lighters, or explosives
Participation with the group is expected
Respect property
Respect one another, staff, and adult leaders
Respect and comply with event schedules

Participants who fail to comply with these expectations may be asked to leave the premises.

I, the participant, have read the rules of conduct, the above evaluation of my health, and permission to participate in the activities. I agree to abide by the stated personal limitations and code of conduct.  My child has my permission to attend Watershed co-op activities.',
    'medical_release_text' => 'This consent form gives permission to seek whatever medical attention is deemed necessary, and releases Community Bible Church and its staff of any liability against personal losses of named child.

I acknowledge that participation in the activity of this ministry involves risk to the participant (and to the participants’ parents or guardians, if the participant is a minor), and may result in various types of injury including, but not limited to, the following:  sickness, bodily injury, death, emotional injury, personal injury, property damage, and financial damage.

In consideration for the opportunity to participate in the activities of this ministry, the participant (or parent/guardian if the participant is a minor) acknowledges and accepts the risks of injury associated with participation in and transportation to and from any activities.  The participant (or parent/guardian) accepts financial responsibility for any injury or other loss sustained during any activities or during transportation to and from any activities, as well as for any medical treatment rendered to the participant that is authorized by the sponsor or its agents, employees, volunteers, or any other representatives (collectively referred to as the “ministry sponsor”).  Further, the participant (or parent/guardian) releases and promises to indemnify, defend, and hold harmless the activity sponsor for any injury arising directly or indirectly out of any activities or transportation to and from activities, whether such injury arises out of negligence of the activity sponsor, the participant, or otherwise.',
    'spring_courses' => [
        'storytime' => ['title' => 'Storytime', 'time' => '9:30 to 10:00', 'tracks' => ['kinder']],
        'american-sign-language' => ['title' => 'American Sign Language', 'time' => '9:30 to 10:00', 'tracks' => ['lower', 'upper'], 'gender' => ['female', 'girl', 'f']],
        'aerospace' => ['title' => 'Aerospace', 'time' => '9:30 to 10:00', 'tracks' => ['lower', 'upper'], 'gender' => ['male', 'boy', 'm']],
        'littles-wiggles' => ['title' => 'Littles Wiggles', 'time' => '10:00 to 10:30', 'tracks' => ['kinder']],
        'weather-wonders' => ['title' => 'Weather Wonders', 'time' => '10:00 to 10:30', 'tracks' => ['lower']],
        'the-art-of-storytelling' => ['title' => 'The Art of Storytelling', 'time' => '10:00 to 10:30', 'tracks' => ['upper']],
        'montessori-numbers' => ['title' => 'Montessori Numbers', 'time' => '11:00 to 12:00', 'tracks' => ['kinder']],
        'missions-around-the-world' => ['title' => 'Missions Around the World', 'time' => '11:00 to 11:30', 'tracks' => ['lower', 'upper']],
        'birds-of-a-feather' => ['title' => 'Birds of a Feather', 'time' => '11:30 to 12:00', 'tracks' => ['lower']],
        'nutrition' => ['title' => 'Nutrition', 'time' => '11:30 to 12:00', 'tracks' => ['upper']],
    ],
    'leaders' => ['johncollinsemail@gmail.com', 'sarahcollins0816@gmail.com'],
];
