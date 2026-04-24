<?php

namespace Database\Seeders;

use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentGroup;
use App\Models\TournamentMatch;
use Illuminate\Database\Seeder;

class TournamentSeeder extends Seeder
{
    public function run(): void
    {
        $tournament = Tournament::query()->updateOrCreate(
            ['slug' => 'pickleball-group-stage-4x4'],
            [
                'name' => 'Giải Pickleball Vòng Bảng 4x4',
                'sport_type' => 'pickleball',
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
            TournamentGroup::query()->updateOrCreate(
                [
                    'tournament_id' => $tournament->id,
                    'code' => $group,
                ],
                [
                    'name' => 'Bảng '.$group,
                ]
            );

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

        TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->where('phase', 'knockout')
            ->delete();

        $footballTournament = Tournament::query()->updateOrCreate(
            ['slug' => 'football-group-stage-4x4'],
            [
                'name' => 'Giải Bóng Đá Vòng Bảng 4x4',
                'sport_type' => 'football',
                'status' => 'ongoing',
            ]
        );

        $footballGroups = [
            'A' => [
                ['code' => 'fa1', 'name' => 'FC Sài Gòn', 'rating' => 5.0],
                ['code' => 'fa2', 'name' => 'FC Hà Nội', 'rating' => 5.0],
                ['code' => 'fa3', 'name' => 'FC Đà Nẵng', 'rating' => 5.0],
                ['code' => 'fa4', 'name' => 'FC Cần Thơ', 'rating' => 5.0],
            ],
            'B' => [
                ['code' => 'fb1', 'name' => 'Bình Dương United', 'rating' => 5.0],
                ['code' => 'fb2', 'name' => 'Đồng Nai Stars', 'rating' => 5.0],
                ['code' => 'fb3', 'name' => 'Huế City', 'rating' => 5.0],
                ['code' => 'fb4', 'name' => 'Quảng Ninh FC', 'rating' => 5.0],
            ],
            'C' => [
                ['code' => 'fc1', 'name' => 'Hải Phòng FC', 'rating' => 5.0],
                ['code' => 'fc2', 'name' => 'Nam Định FC', 'rating' => 5.0],
                ['code' => 'fc3', 'name' => 'Nghệ An FC', 'rating' => 5.0],
                ['code' => 'fc4', 'name' => 'Thanh Hóa FC', 'rating' => 5.0],
            ],
            'D' => [
                ['code' => 'fd1', 'name' => 'Bà Rịa FC', 'rating' => 5.0],
                ['code' => 'fd2', 'name' => 'Long An FC', 'rating' => 5.0],
                ['code' => 'fd3', 'name' => 'An Giang FC', 'rating' => 5.0],
                ['code' => 'fd4', 'name' => 'Kiên Giang FC', 'rating' => 5.0],
            ],
        ];

        $footballTeamMap = [];

        foreach ($footballGroups as $group => $teams) {
            TournamentGroup::query()->updateOrCreate(
                [
                    'tournament_id' => $footballTournament->id,
                    'code' => $group,
                ],
                [
                    'name' => 'Bảng '.$group,
                ]
            );

            foreach ($teams as $team) {
                $record = Team::query()->updateOrCreate(
                    [
                        'tournament_id' => $footballTournament->id,
                        'code' => $team['code'],
                    ],
                    [
                        'group_name' => $group,
                        'name' => $team['name'],
                        'rating' => $team['rating'],
                    ]
                );

                $footballTeamMap[$group][] = $record;
            }
        }

        foreach ($footballTeamMap as $group => $teams) {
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
                        'tournament_id' => $footballTournament->id,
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

        TournamentMatch::query()
            ->where('tournament_id', $footballTournament->id)
            ->where('phase', 'knockout')
            ->delete();
    }
}
