<?php

declare(strict_types=1);

namespace MrLemonIR\BedWarsUI\command;

use MrLemonIR\BedWarsUI\BedWarsPlugin;
use pocketmine\command\Command;
use pocketmine\command\CommandExecutor;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;

final class BedWarsCommand implements CommandExecutor{
    public function __construct(private BedWarsPlugin $plugin){}

    public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool{
        if(!$command->testPermission($sender)){
            return true;
        }
        if(!$sender instanceof Player){
            $sender->sendMessage($this->plugin->getMsg()->get('general.player-only'));
            return true;
        }
        $msg = $this->plugin->getMsg();
        $sub = strtolower((string) ($args[0] ?? 'menu'));

        switch($sub){
            case 'menu':
                $this->plugin->getMenuForms()->openMain($sender);
                break;
            case 'join':
                $arenaName = $args[1] ?? null;
                if($arenaName === null){
                    $this->plugin->getMenuForms()->joinBest($sender);
                    break;
                }
                $arena = $this->plugin->getArenaManager()->getArena($arenaName);
                if($arena === null){
                    $msg->send($sender, 'game.arena-not-found', ['arena' => $arenaName]);
                    break;
                }
                $this->plugin->getMenuForms()->joinArena($sender, $arena);
                break;
            case 'leave':
                $arena = $this->plugin->getArenaManager()->getArenaByPlayer($sender);
                if($arena === null){
                    $msg->send($sender, 'game.not-in-arena');
                    break;
                }
                $arena->leave($sender);
                break;
            case 'stats':
                $target = isset($args[1]) ? $args[1] : $sender->getName();
                $this->plugin->getMenuForms()->openStats($sender, $target);
                break;
            case 'leaderboard':
            case 'top':
                $this->plugin->getMenuForms()->openLeaderboard($sender, 'wins');
                break;
            case 'setup':
                if(!$sender->hasPermission('bedwars.setup')){
                    $msg->send($sender, 'general.no-permission');
                    break;
                }
                $this->plugin->getSetupForms()->openMain($sender);
                break;
            case 'admin':
                if(!$sender->hasPermission('bedwars.admin')){
                    $msg->send($sender, 'general.no-permission');
                    break;
                }
                $this->plugin->getMenuForms()->openAdmin($sender);
                break;
            case 'lang':
            case 'language':
                $lang = strtolower((string) ($args[1] ?? ''));
                if($lang !== 'en' && $lang !== 'fa'){
                    $this->plugin->getMenuForms()->openLanguage($sender);
                    break;
                }
                $msg->setOverride($sender, $lang);
                $msg->send($sender, 'general.lang-set');
                break;
            default:
                $msg->send($sender, 'general.unknown-command');
                break;
        }
        return true;
    }
}
