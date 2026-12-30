<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\stats;

use MrLemonIR\BedWarsUI\BedWarsPlugin;
use pocketmine\utils\Config;

final class StatsManager{
    private const FIELDS = ['kills', 'final_kills', 'beds_broken', 'wins', 'losses', 'xp'];

    private Config $config;
    /** @var array<string, array<string, int>> */
    private array $stats = [];
    private bool $dirty = false;

    public function __construct(private BedWarsPlugin $plugin){
        $file = $plugin->getDataFolder() . 'stats.yml';
        if(!is_file($file)){
            $plugin->saveResource('stats.yml');
        }
        $this->config = new Config($file, Config::YAML, ['players' => []]);
        $players = $this->config->get('players', []);
        if(is_array($players)){
            foreach($players as $name => $data){
                if(is_string($name) && is_array($data)){
                    $this->stats[strtolower($name)] = $this->normalize($data);
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, int>
     */
    private function normalize(array $data) : array{
        $result = [];
        foreach(self::FIELDS as $field){
            $result[$field] = is_numeric($data[$field] ?? null) ? (int) $data[$field] : 0;
        }
        return $result;
    }

    /** @return array<string, int> */
    public function getStats(string $playerName) : array{
        $key = strtolower($playerName);
        if(!isset($this->stats[$key])){
            $this->stats[$key] = $this->normalize([]);
        }
        return $this->stats[$key];
    }

    public function getLevel(string $playerName) : int{
        $xp = $this->getStats($playerName)['xp'];
        return intdiv($xp, 100) + 1;
    }

    public function getXpIntoLevel(string $playerName) : int{
        return $this->getStats($playerName)['xp'] % 100;
    }

    private function add(string $playerName, string $field, int $amount) : void{
        $key = strtolower($playerName);
        if(!isset($this->stats[$key])){
            $this->stats[$key] = $this->normalize([]);
        }
        $this->stats[$key][$field] = ($this->stats[$key][$field] ?? 0) + $amount;
        $this->dirty = true;
    }

    public function addKill(string $playerName) : void{
        $this->add($playerName, 'kills', 1);
    }

    public function addFinalKill(string $playerName) : void{
        $this->add($playerName, 'final_kills', 1);
    }

    public function addBedBroken(string $playerName) : void{
        $this->add($playerName, 'beds_broken', 1);
    }

    public function addWin(string $playerName) : void{
        $this->add($playerName, 'wins', 1);
    }

    public function addLoss(string $playerName) : void{
        $this->add($playerName, 'losses', 1);
    }

    public function addXp(string $playerName, int $amount) : void{
        $this->add($playerName, 'xp', $amount);
    }

    public function reset(string $playerName) : void{
        $this->stats[strtolower($playerName)] = $this->normalize([]);
        $this->dirty = true;
        $this->save();
    }

    /**
     * @return array<int, array{name: string, value: int}>
     */
    public function getLeaderboard(string $field = 'wins', int $limit = 10) : array{
        if(!in_array($field, self::FIELDS, true)){
            $field = 'wins';
        }
        $rows = [];
        foreach($this->stats as $key => $data){
            $rows[] = ['name' => $this->getDisplayName($key), 'value' => $data[$field] ?? 0];
        }
        usort($rows, static fn(array $a, array $b) => $b['value'] <=> $a['value']);
        return array_slice($rows, 0, $limit);
    }

    private function getDisplayName(string $key) : string{
        $player = $this->plugin->getServer()->getPlayerExact($key);
        return $player !== null ? $player->getName() : $key;
    }

    public function save() : void{
        if(!$this->dirty){
            return;
        }
        $out = [];
        foreach($this->stats as $key => $data){
            $out[$key] = $data;
        }
        $this->config->set('players', $out);
        $this->config->save();
        $this->dirty = false;
    }

    public function saveIfDirty() : void{
        $this->save();
    }
}
