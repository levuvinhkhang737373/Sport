<?php

namespace Database\Seeders;

use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use Illuminate\Database\Seeder;

class TournamentSeeder extends Seeder
{
    public function run(): void
    {
        $tournament = Tournament::query()->updateOrCreate(
            ['slug' => 'nkc-pickleball-pro-v5'],
            [
                'name' => 'NKC Pickleball Pro v5.0',
                'sport_type' => 'football',
                'status' => 'ongoing',
            ]
        );

        $groups = [
            'A' => [
                ['code' => 'a1', 'name' => 'Nguyễn Vĩnh Hiệp & Nguyễn Thị Xuân Hường', 'rating' => 4.4],
                ['code' => 'a2', 'name' => 'Nguyễn Việt Trường & Lê Đình Tiến', 'rating' => 4.4],
                ['code' => 'a3', 'name' => 'Phạm Ngọc Vinh & Dương Công Thắng', 'rating' => 4.6],
                ['code' => 'a4', 'name' => 'Nguyễn Lê Nam & Dương Mạnh Lâm', 'rating' => 4.4],
            ],
            'B' => [
                ['code' => 'b1', 'name' => 'Nguyễn Trọng Khôi & Nguyễn Thị Tú Uyên', 'rating' => 4.4],
                ['code' => 'b2', 'name' => 'Nguyễn Chí Đạo & Trần Lương Mạnh Khang', 'rating' => 4.5],
                ['code' => 'b3', 'name' => 'Nguyễn Thị Mỹ Trâm & Vũ Ngọc Nam', 'rating' => 4.4],
                ['code' => 'b4', 'name' => 'Nguyễn Văn Quý & Đoàn Lê Nhật Tiến', 'rating' => 4.2],
            ],
            'C' => [
                ['code' => 'c1', 'name' => 'Nguyễn Vĩnh Hưng & Trần Bảo Trân', 'rating' => 4.3],
                ['code' => 'c2', 'name' => 'Khuất Tuấn Cường & Đặng Thành Lộc', 'rating' => 4.5],
                ['code' => 'c3', 'name' => 'Vương Tiến Thông & Trần Lộc Phúc Khang', 'rating' => 4.5],
                ['code' => 'c4', 'name' => 'Đoàn Lê Nhật Thư & Huỳnh Tấn Đạt', 'rating' => 4.2],
            ],
            'D' => [
                ['code' => 'd1', 'name' => 'Đỗ Hoàng Xi & Bùi Quang Bảo', 'rating' => 4.5],
                ['code' => 'd2', 'name' => 'Tạ Ngọc Mẫn & Đào Viết Xuân', 'rating' => 4.5],
                ['code' => 'd3', 'name' => 'Hoàng Thị Nguyệt & Trần Hoàng Lan Viên', 'rating' => 4.3],
                ['code' => 'd4', 'name' => 'Tất Hớn Nam & Trần Xuân Chiến', 'rating' => 4.2],
            ],
        ];

        $teamMap = [];

        foreach ($groups as $group => $teams) {
            foreach ($teams as $team) {
                $record = Team::query()->updateOrCreate(
                    [
                        'tournament_id' => $tournament->id,
                        'code' => $team['code'],
                    ],
                    [
                        'group_name' => $group,
                        'name' => $team['name'],
                        'rating' => $team['rating'],
                    ]
                );

                $teamMap[$group][] = $record;
            }
        }

        foreach ($teamMap as $group => $teams) {
            $matches = [
                [$teams[0], $teams[1]],
                [$teams[2], $teams[3]],
                [$teams[0], $teams[2]],
                [$teams[1], $teams[3]],
                [$teams[0], $teams[3]],
                [$teams[1], $teams[2]],
            ];


            foreach ($matches as $index => [$team1, $team2]) {
                TournamentMatch::query()->updateOrCreate(
                    [
                        'tournament_id' => $tournament->id,
                        'phase' => 'group',
                        'group_name' => $group,
                        'match_no' => $index + 1,
                    ],
                    [
                        'team_a_id' => $team1->id,
                        'team_b_id' => $team2->id,
                        'status' => 'pending',
                        'score_a' => 0,
                        'score_b' => 0,
                        'score_details' => null,
                    ]
                );
            }
        }

        $knockoutMatches = [
            ['stage' => 'qf', 'match_key' => 'qf1', 'slot_no' => 1],
            ['stage' => 'qf', 'match_key' => 'qf2', 'slot_no' => 2],
            ['stage' => 'qf', 'match_key' => 'qf3', 'slot_no' => 3],
            ['stage' => 'qf', 'match_key' => 'qf4', 'slot_no' => 4],
            ['stage' => 'sf', 'match_key' => 'sf1', 'slot_no' => 1],
            ['stage' => 'sf', 'match_key' => 'sf2', 'slot_no' => 2],
            ['stage' => 'f', 'match_key' => 'f1', 'slot_no' => 1],
        ];

        foreach ($knockoutMatches as $match) {
            TournamentMatch::query()->updateOrCreate(
                [
                    'tournament_id' => $tournament->id,
                    'phase' => 'knockout',
                    'match_key' => $match['match_key'],
                ],
                [
                    'stage' => $match['stage'],
                    'slot_no' => $match['slot_no'],
                    'status' => 'pending',
                    'score_a' => 0,
                    'score_b' => 0,
                    'score_details' => null,
                ]
            );
        }
    }
}
