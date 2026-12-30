<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\form;

use jojoe77777\FormAPI\CustomForm;
use jojoe77777\FormAPI\ModalForm;
use jojoe77777\FormAPI\SimpleForm;
use MrLemonIR\BedWarsUI\arena\Arena;
use MrLemonIR\BedWarsUI\arena\Generator;
use MrLemonIR\BedWarsUI\BedWarsPlugin;
use pocketmine\math\Vector3;
use pocketmine\player\Player;

final class SetupForms{
    public function __construct(private BedWarsPlugin $plugin){}

    private function canSetup(Player $player) : bool{
        if(!$player->hasPermission('bedwars.setup')){
            $this->plugin->getMsg()->send($player, 'general.no-permission');
            return false;
        }
        return true;
    }

    public function openMain(Player $player) : void{
        if(!$this->canSetup($player)){
            return;
        }
        $msg = $this->plugin->getMsg();
        $form = new SimpleForm(function(Player $player, mixed $data) : void{
            if(!is_int($data) || !$this->canSetup($player)){
                return;
            }
            match($data){
                0 => $this->openCreate($player),
                1 => $this->openEditSelect($player),
                2 => $this->openDeleteSelect($player),
                default => null,
            };
        });
        $form->setTitle($msg->text($player, 'setup.title'));
        $form->setContent($msg->text($player, 'setup.content'));
        $form->addButton($msg->text($player, 'setup.create'));
        $form->addButton($msg->text($player, 'setup.edit'));
        $form->addButton($msg->text($player, 'setup.delete'));
        $form->addButton($msg->text($player, 'menu.close'));
        $player->sendForm($form);
    }

    private function openCreate(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $worlds = [];
        foreach($this->plugin->getServer()->getWorldManager()->getWorlds() as $world){
            $worlds[] = $world->getFolderName();
        }
        if(count($worlds) === 0){
            $msg->send($player, 'setup.no-worlds');
            return;
        }
        $form = new CustomForm(function(Player $player, mixed $data) use ($worlds) : void{
            if(!is_array($data) || !$this->canSetup($player)){
                return;
            }
            $msg = $this->plugin->getMsg();
            $name = trim((string) ($data[0] ?? ''));
            $worldIndex = is_int($data[1] ?? null) ? $data[1] : 0;
            $worldName = $worlds[$worldIndex] ?? $worlds[0];
            if($name === ''){
                $msg->send($player, 'setup.name-empty');
                return;
            }
            if($this->plugin->getArenaManager()->getArena($name) !== null){
                $msg->send($player, 'setup.name-exists');
                return;
            }
            $arena = $this->plugin->getArenaManager()->createArena($name, $worldName);
            if($arena === null){
                $msg->send($player, 'setup.create-failed');
                return;
            }
            $arena->setMode(is_int($data[2] ?? null) ? (Arena::modes()[$data[2]] ?? Arena::MODE_SOLO) : Arena::MODE_SOLO);
            $arena->setMinPlayers(is_numeric($data[3] ?? null) ? (int) $data[3] : 2);
            $arena->setCountdownSetting(is_numeric($data[4] ?? null) ? (int) $data[4] : 30);
            $arena->setRespawnSeconds(is_numeric($data[5] ?? null) ? (int) $data[5] : 5);
            $arena->setGameDuration(is_numeric($data[6] ?? null) ? (int) $data[6] : 600);
            $arena->setSuddenDuration(is_numeric($data[7] ?? null) ? (int) $data[7] : 300);
            $arena->setVoidY(is_numeric($data[8] ?? null) ? (float) $data[8] : 0.0);
            $arena->setBuildLimits(is_numeric($data[9] ?? null) ? (int) $data[9] : 0, is_numeric($data[10] ?? null) ? (int) $data[10] : 128);
            $teamCounts = [4, 6, 8];
            $teamIndex = is_int($data[11] ?? null) ? $data[11] : 0;
            $arena->setTeamCount($teamCounts[$teamIndex] ?? 4);
            $arena->setEnabled(false);
            $this->plugin->getArenaManager()->save();
            $msg->send($player, 'setup.created', ['arena' => $arena->getName()]);
            $this->openEditMenu($player, $arena);
        });
        $form->setTitle($msg->text($player, 'setup.create-title'));
        $form->addInput($msg->text($player, 'setup.field-name'));
        $form->addDropdown($msg->text($player, 'setup.field-world'), $worlds);
        $form->addDropdown($msg->text($player, 'setup.field-mode'), [Arena::MODE_SOLO, Arena::MODE_DOUBLES, Arena::MODE_SQUADS]);
        $form->addSlider($msg->text($player, 'setup.field-min-players'), 2, 16, 1, 2);
        $form->addSlider($msg->text($player, 'setup.field-countdown'), 5, 120, 5, 30);
        $form->addSlider($msg->text($player, 'setup.field-respawn'), 1, 20, 1, 5);
        $form->addSlider($msg->text($player, 'setup.field-game-duration'), 60, 1800, 30, 600);
        $form->addSlider($msg->text($player, 'setup.field-sudden'), 30, 900, 30, 300);
        $form->addSlider($msg->text($player, 'setup.field-void-y'), -64, 320, 1, 0);
        $form->addSlider($msg->text($player, 'setup.field-build-min'), -64, 320, 1, 0);
        $form->addSlider($msg->text($player, 'setup.field-build-max'), 0, 320, 1, 128);
        $form->addDropdown($msg->text($player, 'setup.field-team-count'), ['4', '6', '8']);
        $player->sendForm($form);
    }

    private function openEditSelect(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $arenas = array_values($this->plugin->getArenaManager()->getArenas());
        $form = new SimpleForm(function(Player $player, mixed $data) use ($arenas) : void{
            if(!is_int($data) || !$this->canSetup($player)){
                return;
            }
            $arena = $arenas[$data] ?? null;
            if($arena === null){
                $this->openMain($player);
                return;
            }
            $this->openEditMenu($player, $arena);
        });
        $form->setTitle($msg->text($player, 'setup.edit-select-title'));
        $form->setContent($msg->text($player, 'setup.edit-select-content'));
        foreach($arenas as $arena){
            $form->addButton($arena->getName() . "\n" . $msg->text($player, 'setup.arena-line', [
                'world' => $arena->getWorldName(),
                'teams' => count($arena->getTeams()),
                'enabled' => $arena->isEnabled() ? $msg->text($player, 'setup.enabled') : $msg->text($player, 'setup.disabled'),
            ]));
        }
        $form->addButton($msg->text($player, 'menu.back'));
        $player->sendForm($form);
    }

    private function openDeleteSelect(Player $player) : void{
        $msg = $this->plugin->getMsg();
        $arenas = array_values($this->plugin->getArenaManager()->getArenas());
        $form = new SimpleForm(function(Player $player, mixed $data) use ($arenas) : void{
            if(!is_int($data) || !$this->canSetup($player)){
                return;
            }
            $arena = $arenas[$data] ?? null;
            if($arena === null){
                $this->openMain($player);
                return;
            }
            $msg = $this->plugin->getMsg();
            $confirm = new ModalForm(function(Player $player, mixed $data) use ($arena) : void{
                if($data === true){
                    $name = $arena->getName();
                    $this->plugin->getArenaManager()->deleteArena($name);
                    $this->plugin->getMsg()->send($player, 'setup.deleted', ['arena' => $name]);
                    $this->openMain($player);
                } else {
                    $this->openDeleteSelect($player);
                }
            });
            $confirm->setTitle($msg->text($player, 'setup.delete-title'));
            $confirm->setContent($msg->text($player, 'setup.delete-confirm', ['arena' => $arena->getName()]));
            $confirm->setButton1($msg->text($player, 'general.yes'));
            $confirm->setButton2($msg->text($player, 'general.no'));
            $player->sendForm($confirm);
        });
        $form->setTitle($msg->text($player, 'setup.delete-select-title'));
        $form->setContent($msg->text($player, 'setup.delete-select-content'));
        foreach($arenas as $arena){
            $form->addButton($arena->getName());
        }
        $form->addButton($msg->text($player, 'menu.back'));
        $player->sendForm($form);
    }

    public function openEditMenu(Player $player, Arena $arena) : void{
        if(!$this->canSetup($player)){
            return;
        }
        $msg = $this->plugin->getMsg();
        $form = new SimpleForm(function(Player $player, mixed $data) use ($arena) : void{
            if(!is_int($data) || !$this->canSetup($player)){
                return;
            }
            match($data){
                0 => $this->setLobbyHere($player, $arena),
                1 => $this->openTeamSelect($player, $arena, 'spawn'),
                2 => $this->openTeamSelect($player, $arena, 'bed'),
                3 => $this->openTeamSelect($player, $arena, 'forge'),
                4 => $this->openTeamSettingsSelect($player, $arena),
                5 => $this->openGeneralSettings($player, $arena),
                6 => $this->openGeneratorTypeSelect($player, $arena),
                7 => $this->openRemoveGenerator($player, $arena),
                8 => $this->toggleEnabled($player, $arena),
                9 => $this->saveArena($player, $arena),
                10 => $this->openDeleteSelect($player),
                default => $this->openMain($player),
            };
        });
        $form->setTitle($msg->text($player, 'setup.edit-title', ['arena' => $arena->getName()]));
        $form->setContent($this->arenaSummary($player, $arena));
        $form->addButton($msg->text($player, 'setup.button-lobby'));
        $form->addButton($msg->text($player, 'setup.button-spawn'));
        $form->addButton($msg->text($player, 'setup.button-bed'));
        $form->addButton($msg->text($player, 'setup.button-forge'));
        $form->addButton($msg->text($player, 'setup.button-teams'));
        $form->addButton($msg->text($player, 'setup.button-general'));
        $form->addButton($msg->text($player, 'setup.button-add-generator'));
        $form->addButton($msg->text($player, 'setup.button-remove-generator'));
        $form->addButton($arena->isEnabled() ? $msg->text($player, 'setup.button-disable') : $msg->text($player, 'setup.button-enable'));
        $form->addButton($msg->text($player, 'setup.button-save'));
        $form->addButton($msg->text($player, 'setup.delete'));
        $form->addButton($msg->text($player, 'menu.back'));
        $player->sendForm($form);
    }

    private function arenaSummary(Player $player, Arena $arena) : string{
        $msg = $this->plugin->getMsg();
        $lobby = $arena->getLobby();
        $lobbyText = $lobby === null
            ? $msg->text($player, 'setup.not-set')
            : $lobby->getFloorX() . ', ' . $lobby->getFloorY() . ', ' . $lobby->getFloorZ() . ' (' . $lobby->getWorld()->getFolderName() . ')';
        $lines = [
            $msg->text($player, 'setup.summary-world', ['world' => $arena->getWorldName()]),
            $msg->text($player, 'setup.summary-enabled', ['enabled' => $arena->isEnabled() ? $msg->text($player, 'general.yes') : $msg->text($player, 'general.no')]),
            $msg->text($player, 'setup.summary-mode', ['mode' => $arena->getMode(), 'team_size' => $arena->getTeamSize(), 'teams' => count($arena->getTeams()), 'max' => $arena->getMaxPlayers()]),
            $msg->text($player, 'setup.summary-lobby', ['lobby' => $lobbyText]),
            $msg->text($player, 'setup.summary-times', ['countdown' => $arena->getCountdownSetting(), 'respawn' => $arena->getRespawnSeconds(), 'duration' => $arena->getGameDuration(), 'sudden' => $arena->getSuddenDuration()]),
            $msg->text($player, 'setup.summary-limits', ['void' => $arena->getVoidY(), 'min' => $arena->getBuildMinY(), 'max' => $arena->getBuildMaxY()]),
        ];
        foreach($arena->getTeams() as $team){
            $spawn = $team->spawn === null ? $msg->text($player, 'setup.not-set') : ($team->spawn->getFloorX() . ', ' . $team->spawn->getFloorY() . ', ' . $team->spawn->getFloorZ());
            $bed = $team->bed === null ? $msg->text($player, 'setup.not-set') : ($team->bed->getFloorX() . ', ' . $team->bed->getFloorY() . ', ' . $team->bed->getFloorZ());
            $forge = $team->forge === null ? $msg->text($player, 'setup.not-set') : ($team->forge->getFloorX() . ', ' . $team->forge->getFloorY() . ', ' . $team->forge->getFloorZ());
            $lines[] = $msg->text($player, 'setup.summary-team', [
                'team' => $team->name,
                'color' => $team->color,
                'spawn' => $spawn,
                'bed' => $bed,
                'forge' => $forge,
            ]);
        }
        $lines[] = $msg->text($player, 'setup.summary-generators', ['count' => count($arena->getGeneratorTemplates())]);
        return implode("\n", $lines);
    }

    private function setLobbyHere(Player $player, Arena $arena) : void{
        $arena->setLobby($player->getLocation());
        $this->plugin->getArenaManager()->save();
        $this->plugin->getMsg()->send($player, 'setup.lobby-set', [
            'x' => $player->getPosition()->getFloorX(),
            'y' => $player->getPosition()->getFloorY(),
            'z' => $player->getPosition()->getFloorZ(),
        ]);
        $this->openEditMenu($player, $arena);
    }

    private function openTeamSelect(Player $player, Arena $arena, string $action) : void{
        $msg = $this->plugin->getMsg();
        $teams = array_values($arena->getTeams());
        $form = new SimpleForm(function(Player $player, mixed $data) use ($arena, $teams, $action) : void{
            if(!is_int($data) || !$this->canSetup($player)){
                return;
            }
            $team = $teams[$data] ?? null;
            if($team === null){
                $this->openEditMenu($player, $arena);
                return;
            }
            $msg = $this->plugin->getMsg();
            if($player->getWorld()->getFolderName() !== $arena->getWorldName()){
                $msg->send($player, 'setup.wrong-world', ['world' => $arena->getWorldName()]);
                $this->openEditMenu($player, $arena);
                return;
            }
            switch($action){
                case 'spawn':
                    $arena->setTeamSpawn($team->id, $player->getLocation());
                    $msg->send($player, 'setup.spawn-set', ['team' => $team->name]);
                    break;
                case 'bed':
                    $arena->setTeamBed($team->id, new Vector3($player->getPosition()->getFloorX(), $player->getPosition()->getFloorY(), $player->getPosition()->getFloorZ()));
                    $msg->send($player, 'setup.bed-set', ['team' => $team->name]);
                    break;
                case 'forge':
                    $arena->setTeamForge($team->id, $player->getLocation());
                    $msg->send($player, 'setup.forge-set', ['team' => $team->name]);
                    break;
            }
            $this->plugin->getArenaManager()->save();
            $this->openEditMenu($player, $arena);
        });
        $form->setTitle($msg->text($player, 'setup.' . $action . '-select-title'));
        $form->setContent($msg->text($player, 'setup.' . $action . '-select-content'));
        foreach($teams as $team){
            $form->addButton($team->name . ' (' . $team->color . ')');
        }
        $form->addButton($msg->text($player, 'menu.back'));
        $player->sendForm($form);
    }

    private function openTeamSettingsSelect(Player $player, Arena $arena) : void{
        $msg = $this->plugin->getMsg();
        $teams = array_values($arena->getTeams());
        $form = new SimpleForm(function(Player $player, mixed $data) use ($arena, $teams) : void{
            if(!is_int($data) || !$this->canSetup($player)){
                return;
            }
            $team = $teams[$data] ?? null;
            if($team === null){
                $this->openEditMenu($player, $arena);
                return;
            }
            $this->openTeamSettings($player, $arena, $team->id);
        });
        $form->setTitle($msg->text($player, 'setup.team-settings-title'));
        $form->setContent($msg->text($player, 'setup.team-settings-content'));
        foreach($teams as $team){
            $form->addButton($team->name . "\n" . $team->color);
        }
        $form->addButton($msg->text($player, 'menu.back'));
        $player->sendForm($form);
    }

    private function openTeamSettings(Player $player, Arena $arena, string $teamId) : void{
        $team = $arena->getTeamById($teamId);
        if($team === null){
            return;
        }
        $msg = $this->plugin->getMsg();
        $colors = $team::colorNames();
        $form = new CustomForm(function(Player $player, mixed $data) use ($arena, $team, $colors) : void{
            if(!is_array($data) || !$this->canSetup($player)){
                return;
            }
            $team->name = trim((string) ($data[0] ?? $team->name)) !== '' ? trim((string) $data[0]) : $team->name;
            $colorIndex = is_int($data[1] ?? null) ? $data[1] : 0;
            $team->color = $colors[$colorIndex] ?? $team->color;
            if($team->bed !== null){
                $arena->setTeamBed($team->id, $team->bed);
            }
            $this->plugin->getArenaManager()->save();
            $this->plugin->getMsg()->send($player, 'setup.team-updated', ['team' => $team->name]);
            $this->openTeamSettingsSelect($player, $arena);
        });
        $form->setTitle($msg->text($player, 'setup.team-settings-title'));
        $form->addInput($msg->text($player, 'setup.field-team-name'), '', $team->name);
        $form->addDropdown($msg->text($player, 'setup.field-team-color'), $colors, max(0, (int) array_search($team->color, $colors, true)));
        $player->sendForm($form);
    }

    private function openGeneralSettings(Player $player, Arena $arena) : void{
        $msg = $this->plugin->getMsg();
        $modes = Arena::modes();
        $modeIndex = max(0, (int) array_search($arena->getMode(), $modes, true));
        $teamCounts = [4, 6, 8];
        $teamIndex = max(0, (int) array_search(count($arena->getTeams()), $teamCounts, true));
        $form = new CustomForm(function(Player $player, mixed $data) use ($arena, $modes, $teamCounts) : void{
            if(!is_array($data) || !$this->canSetup($player)){
                return;
            }
            $arena->setMode(is_int($data[0] ?? null) ? ($modes[$data[0]] ?? Arena::MODE_SOLO) : $arena->getMode());
            $arena->setMinPlayers(is_numeric($data[1] ?? null) ? (int) $data[1] : $arena->getMinPlayers());
            $arena->setCountdownSetting(is_numeric($data[2] ?? null) ? (int) $data[2] : $arena->getCountdownSetting());
            $arena->setRespawnSeconds(is_numeric($data[3] ?? null) ? (int) $data[3] : $arena->getRespawnSeconds());
            $arena->setGameDuration(is_numeric($data[4] ?? null) ? (int) $data[4] : $arena->getGameDuration());
            $arena->setSuddenDuration(is_numeric($data[5] ?? null) ? (int) $data[5] : $arena->getSuddenDuration());
            $arena->setVoidY(is_numeric($data[6] ?? null) ? (float) $data[6] : $arena->getVoidY());
            $arena->setBuildLimits(
                is_numeric($data[7] ?? null) ? (int) $data[7] : $arena->getBuildMinY(),
                is_numeric($data[8] ?? null) ? (int) $data[8] : $arena->getBuildMaxY()
            );
            $arena->setTeamCount(is_int($data[9] ?? null) ? ($teamCounts[$data[9]] ?? 4) : count($arena->getTeams()));
            $arena->setEnabled((bool) ($data[10] ?? false));
            $this->plugin->getArenaManager()->save();
            $this->plugin->getMsg()->send($player, 'setup.settings-saved');
            $this->openEditMenu($player, $arena);
        });
        $form->setTitle($msg->text($player, 'setup.general-title'));
        $form->addDropdown($msg->text($player, 'setup.field-mode'), $modes, $modeIndex);
        $form->addSlider($msg->text($player, 'setup.field-min-players'), 2, 16, 1, $arena->getMinPlayers());
        $form->addSlider($msg->text($player, 'setup.field-countdown'), 5, 120, 5, $arena->getCountdownSetting());
        $form->addSlider($msg->text($player, 'setup.field-respawn'), 1, 20, 1, $arena->getRespawnSeconds());
        $form->addSlider($msg->text($player, 'setup.field-game-duration'), 60, 1800, 30, $arena->getGameDuration());
        $form->addSlider($msg->text($player, 'setup.field-sudden'), 30, 900, 30, $arena->getSuddenDuration());
        $form->addSlider($msg->text($player, 'setup.field-void-y'), -64, 320, 1, (int) $arena->getVoidY());
        $form->addSlider($msg->text($player, 'setup.field-build-min'), -64, 320, 1, $arena->getBuildMinY());
        $form->addSlider($msg->text($player, 'setup.field-build-max'), 0, 320, 1, $arena->getBuildMaxY());
        $form->addDropdown($msg->text($player, 'setup.field-team-count'), ['4', '6', '8'], $teamIndex);
        $form->addToggle($msg->text($player, 'setup.field-enabled'), $arena->isEnabled());
        $player->sendForm($form);
    }

    private function openGeneratorTypeSelect(Player $player, Arena $arena) : void{
        $msg = $this->plugin->getMsg();
        $types = Generator::types();
        $form = new SimpleForm(function(Player $player, mixed $data) use ($arena, $types) : void{
            if(!is_int($data) || !$this->canSetup($player)){
                return;
            }
            $type = $types[$data] ?? null;
            if($type === null){
                $this->openEditMenu($player, $arena);
                return;
            }
            $this->openGeneratorTierSelect($player, $arena, $type);
        });
        $form->setTitle($msg->text($player, 'setup.generator-type-title'));
        $form->setContent($msg->text($player, 'setup.generator-type-content'));
        foreach($types as $type){
            $form->addButton($msg->text($player, 'gen.' . $type));
        }
        $form->addButton($msg->text($player, 'menu.back'));
        $player->sendForm($form);
    }

    private function openGeneratorTierSelect(Player $player, Arena $arena, string $type) : void{
        $msg = $this->plugin->getMsg();
        $form = new SimpleForm(function(Player $player, mixed $data) use ($arena, $type) : void{
            if(!is_int($data) || !$this->canSetup($player)){
                return;
            }
            if($data >= 3){
                $this->openEditMenu($player, $arena);
                return;
            }
            if($player->getWorld()->getFolderName() !== $arena->getWorldName()){
                $this->plugin->getMsg()->send($player, 'setup.wrong-world', ['world' => $arena->getWorldName()]);
                $this->openEditMenu($player, $arena);
                return;
            }
            $tier = $data + 1;
            $arena->addGeneratorTemplate(new Generator($type, $tier, new Vector3($player->getPosition()->getFloorX(), $player->getPosition()->getFloorY(), $player->getPosition()->getFloorZ()), null));
            $this->plugin->getArenaManager()->save();
            $this->plugin->getMsg()->send($player, 'setup.generator-added', ['type' => $type, 'tier' => $tier]);
            $this->openEditMenu($player, $arena);
        });
        $form->setTitle($msg->text($player, 'setup.generator-tier-title'));
        $form->setContent($msg->text($player, 'setup.generator-tier-content', ['type' => $type]));
        $form->addButton($msg->text($player, 'setup.tier', ['tier' => 1]));
        $form->addButton($msg->text($player, 'setup.tier', ['tier' => 2]));
        $form->addButton($msg->text($player, 'setup.tier', ['tier' => 3]));
        $form->addButton($msg->text($player, 'menu.back'));
        $player->sendForm($form);
    }

    private function openRemoveGenerator(Player $player, Arena $arena) : void{
        $msg = $this->plugin->getMsg();
        $generators = $arena->getGeneratorTemplates();
        $form = new SimpleForm(function(Player $player, mixed $data) use ($arena, $generators) : void{
            if(!is_int($data) || !$this->canSetup($player)){
                return;
            }
            if(!isset($generators[$data])){
                $this->openEditMenu($player, $arena);
                return;
            }
            $arena->removeGeneratorTemplate($data);
            $this->plugin->getArenaManager()->save();
            $this->plugin->getMsg()->send($player, 'setup.generator-removed');
            $this->openRemoveGenerator($player, $arena);
        });
        $form->setTitle($msg->text($player, 'setup.generator-remove-title'));
        $form->setContent($msg->text($player, 'setup.generator-remove-content'));
        foreach($generators as $generator){
            $pos = $generator->getPosition();
            $form->addButton($msg->text($player, 'setup.generator-line', [
                'type' => $this->plugin->getMsg()->text($player, 'gen.' . $generator->getType()),
                'tier' => $generator->getTier(),
                'x' => $pos->getFloorX(),
                'y' => $pos->getFloorY(),
                'z' => $pos->getFloorZ(),
            ]));
        }
        $form->addButton($msg->text($player, 'menu.back'));
        $player->sendForm($form);
    }

    private function toggleEnabled(Player $player, Arena $arena) : void{
        $arena->setEnabled(!$arena->isEnabled());
        $this->plugin->getArenaManager()->save();
        $this->plugin->getMsg()->send($player, 'setup.enabled-changed', [
            'enabled' => $arena->isEnabled() ? $this->plugin->getMsg()->text($player, 'general.yes') : $this->plugin->getMsg()->text($player, 'general.no'),
        ]);
        $this->openEditMenu($player, $arena);
    }

    private function saveArena(Player $player, Arena $arena) : void{
        $this->plugin->getArenaManager()->save();
        $this->plugin->getMsg()->send($player, 'setup.saved', ['arena' => $arena->getName()]);
        $this->openEditMenu($player, $arena);
    }
}
