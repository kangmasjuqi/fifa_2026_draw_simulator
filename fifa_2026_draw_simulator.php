<?php
/**
 * FIFA WORLD CUP 2026 — FINAL DRAW SIMULATOR
 * ============================================
 * Simulates the actual draw mechanism used for the 48-team, 12-group
 * World Cup 2026 draw (Washington D.C., 5 Dec 2025), including:
 *
 *   1. Four pots of 12 teams, ranking-based (hosts auto-Pot 1)
 *   2. Host pre-seeding (Mexico -> A1, Canada -> B1, USA -> D1)
 *   3. Random draw of remaining Pot 1 teams into the other 9 groups
 *   4. "Tennis-style" knockout pathway separation for the top 4 ranked
 *      teams (Spain/Argentina kept apart from each other's pathway,
 *      France/England likewise) until at least the semifinal
 *   5. Fixed position-allocation grid for Pots 2-4 (per FIFA's
 *      published pattern, three sets of four groups each)
 *   6. Confederation clash rule: max 1 team per confederation per
 *      group, except UEFA which may have up to 2
 *   7. Special confederation exclusions for the two inter-confederation
 *      playoff slots (Pot 4 "FIFA Playoff 1 / 2" placeholders)
 *
 * Run:  php fifa_2026_draw_simulator.php
 *
 * Re-running produces a different (but always rule-valid) draw, just
 * like the real ceremony would if it were re-rolled.
 */

declare(strict_types=1);

// ---------------------------------------------------------------------
// 1. STATIC DATA — the 48 competing teams, their pot, and confederation
// ---------------------------------------------------------------------
// Pot 1 hosts are flagged separately so they can be pre-seeded.

const HOSTS = [
    'Mexico'  => ['confed' => 'CONCACAF', 'group' => 'A'],
    'Canada'  => ['confed' => 'CONCACAF', 'group' => 'B'],
    'USA'     => ['confed' => 'CONCACAF', 'group' => 'D'],
];

const POT1_OTHERS = [ // the other 9 Pot 1 teams, drawn freely
    'Spain'       => 'UEFA',
    'Argentina'   => 'CONMEBOL',
    'France'      => 'UEFA',
    'England'     => 'UEFA',
    'Brazil'      => 'CONMEBOL',
    'Portugal'    => 'UEFA',
    'Netherlands' => 'UEFA',
    'Belgium'     => 'UEFA',
    'Germany'     => 'UEFA',
];

const POT2 = [
    'Croatia'     => 'UEFA',
    'Morocco'     => 'CAF',
    'Colombia'    => 'CONMEBOL',
    'Uruguay'     => 'CONMEBOL',
    'Switzerland' => 'UEFA',
    'Japan'       => 'AFC',
    'Senegal'     => 'CAF',
    'Iran'        => 'AFC',
    'South Korea' => 'AFC',
    'Ecuador'     => 'CONMEBOL',
    'Austria'     => 'UEFA',
    'Australia'   => 'AFC',
];

const POT3 = [
    'Norway'        => 'UEFA',
    'Panama'        => 'CONCACAF',
    'Egypt'         => 'CAF',
    'Algeria'       => 'CAF',
    'Scotland'      => 'UEFA',
    'Paraguay'      => 'CONMEBOL',
    'Tunisia'       => 'CAF',
    'Ivory Coast'   => 'CAF',
    'Uzbekistan'    => 'AFC',
    'Qatar'         => 'AFC',
    'Saudi Arabia'  => 'AFC',
    'South Africa'  => 'CAF',
];

const POT4 = [
    'Jordan'      => 'AFC',
    'Cape Verde'  => 'CAF',
    'Ghana'       => 'CAF',
    'Curacao'     => 'CONCACAF',
    'Haiti'       => 'CONCACAF',
    'New Zealand' => 'OFC',
    // Resolved 31 March 2026:
    'Bosnia and Herzegovina' => 'UEFA', // won UEFA Path A (beat Wales, then Italy on pens)
    'Sweden'                 => 'UEFA', // won UEFA Path B (beat Ukraine, then Poland)
    'Turkiye'                => 'UEFA', // won UEFA Path C (beat Romania, then Kosovo)
    'Czechia'                => 'UEFA', // won UEFA Path D (beat Ireland, then Denmark on pens)
    'DR Congo'                => 'CAF',  // won FIFA Playoff Pathway 1 (vs New Caledonia/Jamaica)
    'Iraq'                    => 'AFC',  // won FIFA Playoff Pathway 2 (vs Bolivia/Suriname)
];

// NOTE: Now that the March 2026 playoffs have been played, the six
// formerly-undetermined Pot 4 slots above carry their teams' *real*
// confederations (UEFA, CAF, AFC), so no special exclusion list is
// needed anymore — the general "max 1 per confed (2 for UEFA)" rule
// below covers them like any other team. Kept as an empty map so the
// rest of the engine's exclusion-lookup code still works unchanged.
const PLAYOFF_EXCLUSIONS = [];

const ALL_GROUPS = ['A','B','C','D','E','F','G','H','I','J','K','L'];

// FIFA's published position-allocation grid (Pots 2-4 -> group slots)
const POSITION_PATTERN = [
    'set1' => ['groups' => ['A','D','G','J'], 'pos' => [2 => 'pot3', 3 => 'pot2', 4 => 'pot4']],
    'set2' => ['groups' => ['B','E','H','K'], 'pos' => [2 => 'pot4', 3 => 'pot3', 4 => 'pot2']],
    'set3' => ['groups' => ['C','F','I','L'], 'pos' => [2 => 'pot2', 3 => 'pot4', 4 => 'pot3']],
];

// Knockout-pathway split: Groups A-F feed Pathway 1, Groups G-L feed
// Pathway 2 (mirrors the real bracket's two semifinal pathways).
const PATHWAY_1_GROUPS = ['A','B','C','D','E','F'];
const PATHWAY_2_GROUPS = ['G','H','I','J','K','L'];

// The four protected teams that must be split two-and-two across the
// pathways, exactly as FIFA did to keep Spain/Argentina and
// France/England apart until at least the semifinal.
const PROTECTED_PAIRS = [
    ['Spain', 'Argentina'],
    ['France', 'England'],
];

const MAX_ATTEMPTS = 5000; // safety valve for the retry/backtrack loops


// ---------------------------------------------------------------------
// 2. DRAW ENGINE
// ---------------------------------------------------------------------

/** Returns confederation for a team across all pots. */
function confederationOf(string $team, array $confedIndex): string
{
    return $confedIndex[$team] ?? 'UNKNOWN';
}

/**
 * Step A — place the three hosts, then randomly draw the remaining 9
 * Pot 1 teams into the other 9 groups, honoring the top-4 pathway
 * separation rule. Retries the random draw until the constraint is
 * satisfied (mirrors a real draw re-pulling a ball that breaks a rule).
 */
function drawPot1(): array
{
    $groups = [];
    foreach (ALL_GROUPS as $g) {
        $groups[$g] = [1 => null, 2 => null, 3 => null, 4 => null];
    }
    foreach (HOSTS as $team => $info) {
        $groups[$info['group']][1] = $team;
    }

    $remainingGroups = array_values(array_diff(ALL_GROUPS, ['A','B','D']));
    $pot1Others = array_keys(POT1_OTHERS);

    for ($attempt = 0; $attempt < MAX_ATTEMPTS; $attempt++) {
        $teams = $pot1Others;
        shuffle($teams);
        $slots = $remainingGroups;
        // (slots order doesn't need shuffling — teams are already random)
        $assignment = array_combine($slots, $teams);

        if (pathwaysAreValid($assignment)) {
            foreach ($assignment as $g => $team) {
                $groups[$g][1] = $team;
            }
            return $groups;
        }
    }

    throw new RuntimeException('Could not satisfy pathway separation rule after ' . MAX_ATTEMPTS . ' attempts.');
}

/** Checks whether a proposed Pot 1 group assignment keeps each protected pair on opposite pathways. */
function pathwaysAreValid(array $assignment): bool
{
    $groupOf = array_flip($assignment); // team => group

    foreach (PROTECTED_PAIRS as [$teamA, $teamB]) {
        $groupA = $groupOf[$teamA] ?? null;
        $groupB = $groupOf[$teamB] ?? null;
        if ($groupA === null || $groupB === null) {
            continue; // team not in this Pot 1 batch (shouldn't happen here)
        }
        $pathwayA = in_array($groupA, PATHWAY_1_GROUPS, true) ? 1 : 2;
        $pathwayB = in_array($groupB, PATHWAY_1_GROUPS, true) ? 1 : 2;
        if ($pathwayA === $pathwayB) {
            return false; // same pathway -> violates separation rule
        }
    }
    return true;
}

/**
 * Step B — draw Pots 2, 3 and 4 into their pre-determined position
 * slots (per FIFA's position-allocation grid), enforcing the
 * confederation clash rule (max 1 per confed per group, UEFA max 2)
 * plus the special playoff-placeholder exclusions.
 */
function drawRemainingPots(array $groups, array $confedIndex): array
{
    // Build the full, randomly-ordered list of (group, position, potKey)
    // slots that still need filling. We then fill them one at a time,
    // each time picking a uniformly random *valid* candidate from the
    // remaining pool for that slot's pot — exactly what a real draw
    // does when an official re-pulls a ball that would break a rule.
    $slots = [];
    foreach (POSITION_PATTERN as $set) {
        foreach ($set['groups'] as $g) {
            foreach ($set['pos'] as $position => $potKey) {
                $slots[] = [$g, $position, $potKey];
            }
        }
    }

    for ($attempt = 0; $attempt < MAX_ATTEMPTS; $attempt++) {
        $trialGroups = $groups; // fresh copy each attempt
        $pots = [
            'pot2' => array_keys(POT2),
            'pot3' => array_keys(POT3),
            'pot4' => array_keys(POT4),
        ];
        $orderedSlots = $slots;
        shuffle($orderedSlots); // randomize the order groups get filled, like a live draw

        $ok = true;

        foreach ($orderedSlots as [$g, $position, $potKey]) {
            $pool = $pots[$potKey];
            shuffle($pool);

            $chosenIndex = null;
            foreach ($pool as $idx => $candidate) {
                if (fitsConfederationRule($trialGroups[$g], $candidate, $confedIndex)) {
                    $chosenIndex = $idx;
                    break;
                }
            }

            if ($chosenIndex === null) {
                $ok = false; // dead end — no valid candidate left for this slot
                break;
            }

            $team = $pool[$chosenIndex];
            $trialGroups[$g][$position] = $team;

            // remove the chosen team from its real pot list
            $realIdx = array_search($team, $pots[$potKey], true);
            array_splice($pots[$potKey], $realIdx, 1);
        }

        if ($ok && allSlotsFilled($trialGroups)) {
            return $trialGroups;
        }
    }

    throw new RuntimeException('Could not complete a confederation-valid draw after ' . MAX_ATTEMPTS . ' attempts.');
}

/** Confederation clash check, including the playoff-placeholder exclusions. */
function fitsConfederationRule(array $group, string $candidate, array $confedIndex): bool
{
    $candidateConfed = confederationOf($candidate, $confedIndex);
    $existingConfeds = [];

    foreach ($group as $occupant) {
        if ($occupant !== null) {
            $existingConfeds[] = confederationOf($occupant, $confedIndex);
        }
    }

    // Special handling: playoff placeholders carry a virtual confed code
    // (PO1 / PO2) that must avoid specific *real* confederations already
    // present in the group, and vice versa.
    if (isset(PLAYOFF_EXCLUSIONS[$candidateConfed])) {
        foreach ($existingConfeds as $ec) {
            if (in_array($ec, PLAYOFF_EXCLUSIONS[$candidateConfed], true)) {
                return false;
            }
        }
    }
    foreach ($existingConfeds as $ec) {
        if (isset(PLAYOFF_EXCLUSIONS[$ec]) && in_array($candidateConfed, PLAYOFF_EXCLUSIONS[$ec], true)) {
            return false;
        }
    }

    // General rule: UEFA may appear twice per group, everyone else once.
    $sameConfedCount = count(array_filter($existingConfeds, fn($c) => $c === $candidateConfed));
    $limit = $candidateConfed === 'UEFA' ? 2 : 1;

    return $sameConfedCount < $limit;
}

function allSlotsFilled(array $groups): bool
{
    foreach ($groups as $slots) {
        foreach ($slots as $occupant) {
            if ($occupant === null) {
                return false;
            }
        }
    }
    return true;
}

/** Builds a flat team => confederation lookup across every pot. */
function buildConfederationIndex(): array
{
    $index = [];
    foreach (HOSTS as $team => $info) {
        $index[$team] = $info['confed'];
    }
    $index += POT1_OTHERS;
    $index += POT2;
    $index += POT3;
    $index += POT4;
    return $index;
}


// ---------------------------------------------------------------------
// 3. RUN THE DRAW
// ---------------------------------------------------------------------

$confedIndex = buildConfederationIndex();

$groupsWithPot1 = drawPot1();
$finalGroups    = drawRemainingPots($groupsWithPot1, $confedIndex);

// ---------------------------------------------------------------------
// 4. REPORT
// ---------------------------------------------------------------------

function pathwayLabel(string $group): string
{
    return in_array($group, PATHWAY_1_GROUPS, true) ? 'Pathway 1' : 'Pathway 2';
}

echo "==========================================================\n";
echo " FIFA WORLD CUP 2026 — SIMULATED FINAL DRAW\n";
echo "==========================================================\n\n";

foreach (ALL_GROUPS as $g) {
    echo "Group {$g}  (" . pathwayLabel($g) . ")\n";
    foreach ($finalGroups[$g] as $pos => $team) {
        $confed = confederationOf($team, $confedIndex);
        printf("  %d. %-18s [%s]\n", $pos, $team, $confed);
    }
    echo "\n";
}

echo "----------------------------------------------------------\n";
echo " TOP-4 KNOCKOUT PATHWAY CHECK\n";
echo "----------------------------------------------------------\n";

$groupOfTeam = [];
foreach ($finalGroups as $g => $slots) {
    foreach ($slots as $team) {
        $groupOfTeam[$team] = $g;
    }
}

foreach (PROTECTED_PAIRS as [$teamA, $teamB]) {
    $gA = $groupOfTeam[$teamA];
    $gB = $groupOfTeam[$teamB];
    printf(
        "  %-10s Group %s (%s)   |   %-10s Group %s (%s)\n",
        $teamA, $gA, pathwayLabel($gA),
        $teamB, $gB, pathwayLabel($gB)
    );
}

echo "\nIf both teams in a pair win their groups, they cannot meet\n";
echo "before the semifinal. Pairs on opposite pathways (1 vs 2)\n";
echo "cannot meet before the final.\n";