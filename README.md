# BedWarsUI

A full-featured BedWars plugin for PocketMine-MP 5 with a fully form-driven setup wizard and menus (FormAPI).
Every setup action, shop page, stats page and admin action is available as a form. No manual config editing is needed.

## Requirements

- PocketMine-MP **5.24.0** (last release for Minecraft Bedrock **1.21.50**, API **5.x.x**)
  - Release: https://github.com/pmmp/PocketMine-MP/releases/tag/5.24.0
- FormAPI fork for PocketMine-MP 5:
  - https://github.com/Azvyl/FormAPI-PM (libFormAPI 2.1.1, `api: [4.0.0, 5.0.0]`, provided plugin name `FormAPI`)
  - Alternative fork: https://github.com/ClickedTran/FormAPI
- PHP 8.1+ (PocketMine-MP 5.24.0 requires PHP 8.1/8.2)
- This plugin declares `depend: [FormAPI]` in `plugin.yml`.

## Installation

1. Start PocketMine-MP 5.24.0 once so the `plugins/` folder exists.
2. Build FormAPI fork into a phar (clone the fork and build with Poggit, or use a prebuilt `FormAPI.phar`) and put `FormAPI.phar` in `plugins/`.
3. Build this plugin into `BedWarsUI.phar` and put it in `plugins/`:

   ```bash
   php -d phar.readonly=0 build.php
   cp BedWarsUI.phar /path/to/server/plugins/
   ```

   Alternatively download a release phar from the Releases page.
4. Restart the server. Files are created in `plugin_data/BedWarsUI/`:
   - `config.yml`
   - `arenas.yml`
   - `stats.yml`
   - `messages_en.yml`
   - `messages_fa.yml`

## Arena setup (all with forms)

Give yourself permission (op has everything) and run `/bw setup`.

1. **Create New Arena** - form for name, world, mode (solo / doubles / squads), min players, countdown, respawn time, game duration, sudden death duration, void Y, build limits and number of teams (4 / 6 / 8).
2. In the arena edit menu, stand at each place and tap:
   - **Set Lobby** - uses your current position.
   - **Set Team Spawn** - pick a team, uses your current position.
   - **Set Team Bed** - stand on the bed block and pick a team.
   - **Set Team Forge Generator** - stand at the forge position and pick a team (iron generator with forge tiers).
   - **Team Names and Colors** - change team name and color (colored wool, beds and leather armor follow the color).
   - **General Settings** - change mode, times, limits, team count and enable/disable.
   - **Add Generator** - stand at the spot, pick type (iron / gold / diamond / emerald) and tier (1-3).
   - **Remove Generator** - pick a generator from the list.
3. **Enable Arena** and tap **Save Arena**. The arena is now visible in `/bw` -> Arenas.

## Gameplay features

- Teams: 4 to 8 teams, solo / doubles / squads, colored wool, beds and leather armor.
- Resource generators: iron, gold, diamond, emerald with 3 tiers and configurable timing.
- Team upgrades bought with diamonds: Sharpness, Protection, Forge (raises generator tier) and Trap (Slowness for intruders).
- Shop with categories: Blocks, Weapons, Armor, Tools, Potions, Misc, Team Upgrades.
- Special items: Ender Pearl, Fireball, TNT, Popup Tower, splash potions, Compass Tracker, Iron Golem, Silverfish, Golden Apple.
- Bed destruction, respawn timer, spectator mode, sudden death (all beds destroyed) and game end.
- Build limits, void death, arena map protection (only placed blocks can be broken, beds handled separately).
- Stats: kills, final kills, beds broken, wins, losses, XP and level, plus leaderboard.
- Messages in English and Persian. Each player can pick a language from the menu or `/bw lang fa`.

## Commands

| Command | Description | Permission |
| --- | --- | --- |
| `/bw` or `/bw menu` | Open the main menu form | `bedwars.command` |
| `/bw join [arena]` | Join an arena, or quick join | `bedwars.command` |
| `/bw leave` | Leave the arena | `bedwars.command` |
| `/bw stats [player]` | Open the stats form | `bedwars.command` |
| `/bw leaderboard` | Open the leaderboard form | `bedwars.command` |
| `/bw setup` | Open the arena setup wizard | `bedwars.setup` |
| `/bw admin` | Open the admin panel | `bedwars.admin` |
| `/bw lang [en\|fa]` | Change language | `bedwars.command` |

## Permissions

| Permission | Default | Description |
| --- | --- | --- |
| `bedwars.command` | true | Use `/bw` |
| `bedwars.setup` | op | Open the setup wizard |
| `bedwars.admin` | op | Admin panel, force start/stop, reload, reset stats |

## Default config (`resources/config.yml`)

```yaml
language: en
auto-language: true
game:
  default-countdown: 30
  default-respawn: 5
  default-game-duration: 600
  default-sudden-death: 300
  end-delay: 10
  respawn-protection: 3
generators:
  iron: {tier1: 1.5, tier2: 1.25, tier3: 1.0}
  gold: {tier1: 6.0, tier2: 5.0, tier3: 4.0}
  diamond: {tier1: 30.0, tier2: 25.0, tier3: 20.0}
  emerald: {tier1: 65.0, tier2: 55.0, tier3: 45.0}
upgrades:
  sharpness: {max: 2, costs: [2, 4]}
  protection: {max: 4, costs: [2, 4, 6, 8]}
  forge: {max: 2, costs: [2, 4]}
  trap: {max: 1, costs: [2]}
```

The shipped `resources/config.yml` is the full default config. Arena data lives in `plugin_data/BedWarsUI/arenas.yml`, and the plugin writes it for you.

## Build check

```bash
find src -name '*.php' -print0 | xargs -0 -n1 php -l
```
