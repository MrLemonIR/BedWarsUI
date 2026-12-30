<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI;

use MrLemonIR\BedWarsUI\arena\ArenaManager;
use MrLemonIR\BedWarsUI\command\BedWarsCommand;
use MrLemonIR\BedWarsUI\form\MenuForms;
use MrLemonIR\BedWarsUI\form\SetupForms;
use MrLemonIR\BedWarsUI\listener\GameListener;
use MrLemonIR\BedWarsUI\shop\Shop;
use MrLemonIR\BedWarsUI\stats\StatsManager;
use MrLemonIR\BedWarsUI\util\Msg;
use pocketmine\command\PluginCommand;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;

final class BedWarsPlugin extends PluginBase{
    private Msg $msg;
    private ArenaManager $arenaManager;
    private StatsManager $stats;
    private Shop $shop;
    private SetupForms $setupForms;
    private MenuForms $menuForms;

    protected function onEnable() : void{
        $this->saveDefaultConfig();
        foreach(['arenas.yml', 'stats.yml', 'messages_en.yml', 'messages_fa.yml'] as $resource){
            if(!is_file($this->getDataFolder() . $resource)){
                $this->saveResource($resource);
            }
        }

        $this->msg = new Msg($this);
        $this->arenaManager = new ArenaManager($this);
        $this->stats = new StatsManager($this);
        $this->shop = new Shop($this);
        $this->setupForms = new SetupForms($this);
        $this->menuForms = new MenuForms($this);

        $this->getServer()->getPluginManager()->registerEvents(new GameListener($this), $this);
        $command = $this->getCommand('bw');
        if($command instanceof PluginCommand){
            $command->setExecutor(new BedWarsCommand($this));
        }

        $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function() : void{
            $this->arenaManager->tickAll();
        }), 20);

        $this->getLogger()->info("BedWarsUI enabled. Arenas loaded: " . count($this->arenaManager->getArenas()));
    }

    protected function onDisable() : void{
        if(isset($this->arenaManager)){
            $this->arenaManager->shutdown();
        }
        if(isset($this->stats)){
            $this->stats->save();
        }
    }

    public function reloadAll() : void{
        $this->reloadConfig();
        $this->msg->reload();
        $this->arenaManager->shutdown();
        $this->arenaManager = new ArenaManager($this);
    }

    public function getMsg() : Msg{
        return $this->msg;
    }

    public function getArenaManager() : ArenaManager{
        return $this->arenaManager;
    }

    public function getStats() : StatsManager{
        return $this->stats;
    }

    public function getShop() : Shop{
        return $this->shop;
    }

    public function getSetupForms() : SetupForms{
        return $this->setupForms;
    }

    public function getMenuForms() : MenuForms{
        return $this->menuForms;
    }
}
