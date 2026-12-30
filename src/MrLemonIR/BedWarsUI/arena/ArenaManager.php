<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\arena;

use MrLemonIR\BedWarsUI\BedWarsPlugin;
use pocketmine\player\Player;
use pocketmine\utils\Config;

final class ArenaManager{
    private Config $config;
    /** @var array<string, Arena> */
    private array $arenas = [];

    public function __construct(private BedWarsPlugin $plugin){
        $file = $plugin->getDataFolder() . 'arenas.yml';
        if(!is_file($file)){
            $plugin->saveResource('arenas.yml');
        }
        $this->config = new Config($file, Config::YAML, ['arenas' => []]);
        $data = $this->config->get('arenas', []);
        if(is_array($data)){
            foreach($data as $name => $arenaData){
                if(is_string($name) && is_array($arenaData)){
                    $this->arenas[$name] = new Arena($plugin, $name, $arenaData);
                }
            }
        }
    }

    public function getArena(string $name) : ?Arena{
        if(isset($this->arenas[$name])){
            return $this->arenas[$name];
        }
        foreach($this->arenas as $arenaName => $arena){
            if(strcasecmp($arenaName, $name) === 0){
                return $arena;
            }
        }
        return null;
    }

    /** @return array<string, Arena> */
    public function getArenas() : array{
        return $this->arenas;
    }

    public function createArena(string $name, string $worldName) : ?Arena{
        if(trim($name) === '' || isset($this->arenas[$name])){
            return null;
        }
        if($this->plugin->getServer()->getWorldManager()->getWorldByName($worldName) === null){
            return null;
        }
        $arena = new Arena($this->plugin, $name, ['world' => $worldName]);
        $this->arenas[$name] = $arena;
        $this->save();
        return $arena;
    }

    public function deleteArena(string $name) : bool{
        $arena = $this->getArena($name);
        if($arena === null){
            return false;
        }
        $arena->shutdown();
        unset($this->arenas[$arena->getName()]);
        $this->save();
        return true;
    }

    public function getArenaByPlayer(Player $player) : ?Arena{
        foreach($this->arenas as $arena){
            if($arena->isInArena($player)){
                return $arena;
            }
        }
        return null;
    }

    public function findJoinableArena() : ?Arena{
        $best = null;
        foreach($this->arenas as $arena){
            if(!$arena->isEnabled() || !$arena->isWaiting() || $arena->getLobby() === null){
                continue;
            }
            if($arena->getPlayerCount() >= $arena->getMaxPlayers()){
                continue;
            }
            if($best === null || $arena->getPlayerCount() > $best->getPlayerCount()){
                $best = $arena;
            }
        }
        return $best;
    }

    public function tickAll() : void{
        foreach($this->arenas as $arena){
            $arena->tick();
        }
    }

    public function save() : void{
        $out = [];
        foreach($this->arenas as $name => $arena){
            $out[$name] = $arena->toArray();
        }
        $this->config->set('arenas', $out);
        $this->config->save();
    }

    public function shutdown() : void{
        foreach($this->arenas as $arena){
            $arena->shutdown();
        }
        $this->save();
    }
}
