# FIFA World Cup 2026 — Draw Simulator

A PHP script that simulates the official draw mechanism used to build the 12 groups of the 2026 FIFA World Cup (Canada / Mexico / USA, 48 teams).

Each run produces a fresh, randomized draw that still satisfies every real-world rule FIFA applied at the actual Final Draw (Washington D.C., 5 December 2025).

## What it simulates

- **Four pots of 12 teams**, based on the November 2025 FIFA World Ranking
- **Host pre-seeding** — Mexico → Group A, Canada → Group B, USA → Group D
- **Random draw of the remaining Pot 1 teams** into the other 9 groups
- **Top-4 knockout pathway separation** — Spain/Argentina and France/England are kept on opposite bracket pathways so they can't meet before the semifinal (the "tennis-style" rule FIFA introduced for 2026)
- **FIFA's fixed position-allocation grid** for Pots 2–4 (three sets of four groups, each with its own pot-to-slot pattern)
- **Confederation clash rule** — max 1 team per confederation per group, except UEFA, which may have up to 2
- **Real, final team list** — including all six teams that came through the March 2026 playoffs (Bosnia and Herzegovina, Sweden, Türkiye, Czechia, DR Congo, Iraq)

## Requirements

- PHP 8.0 or later (no external dependencies)

## Usage

```bash
php fifa_2026_draw_simulator.php
```

Run it again for a different valid draw — pots, host seeding, and pathway/confederation rules are re-applied and re-validated every time.

### Example output

```
Group A  (Pathway 1)
  1. Mexico             [CONCACAF]
  2. Saudi Arabia       [AFC]
  3. Uruguay            [CONMEBOL]
  4. New Zealand        [OFC]
...
----------------------------------------------------------
 TOP-4 KNOCKOUT PATHWAY CHECK
----------------------------------------------------------
  Spain      Group E (Pathway 1)   |   Argentina  Group I (Pathway 2)
  France     Group G (Pathway 2)   |   England    Group C (Pathway 1)
```

## How the algorithm works

1. **Pot 1** — hosts are placed first, then the remaining 9 Pot 1 teams are randomly assigned to the other groups. If the assignment puts Spain/Argentina or France/England on the same bracket pathway, the draw retries until it doesn't.
2. **Pots 2–4** — every group/position slot is filled one at a time in random order. For each slot, a random candidate is pulled from the relevant pot and checked against the confederation rule before being accepted; if no valid candidate remains for a slot, that whole attempt restarts. This mirrors a real draw official re-pulling a ball that would break a rule.

## Disclaimer

This is a personal/educational simulation, not an official FIFA tool, and isn't affiliated with or endorsed by FIFA. Team and pot data reflects the actual 2026 World Cup draw as finalized after the March 2026 playoffs.

## License

MIT — do whatever you'd like with this, just don't claim it's official FIFA software.
