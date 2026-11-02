<?php
$tableId = (int) ($_GET['id'] ?? 0);
if ($tableId <= 0) {
    redirect('/?page=poker');
}
?>
<link rel="stylesheet" href="<?= asset('assets/css/poker.css') ?>">

<div class="poker-wrapper" id="poker" data-table-id="<?= $tableId ?>">
    <div class="poker-topbar">
        <div>
            <button class="btn-nav" onclick="Poker.leave()"><?= icon('back') ?>Quitter la table</button>
            <div class="table-title" id="table-title"></div>
        </div>
        <div class="host-panel" id="host-panel" style="display:none;">
            <div class="title"><?= icon('crown') ?> Capitaine de table</div>
            <button class="btn-admin btn-go" id="btn-host-start" onclick="Poker.start()"><?= icon('cards') ?>Distribuer</button>
            <button class="btn-admin btn-bot" id="btn-add-bot" onclick="Poker.addBot()"><?= icon('skull') ?>Ajouter un bot</button>
        </div>
    </div>

    <div class="poker-toast" id="toast"></div>

    <div class="poker-table">
        <div class="table-felt">
            <div class="logo-center">Texas Hold'em<small>tripot du Pavillon noir</small></div>
            <div class="board-area">
                <div class="pot-container">POT <span id="pot-amount">0</span> $</div>
                <div id="community-cards" class="community-cards"></div>
                <div id="game-feedback" class="game-feedback">Connexion…</div>
                <div id="winner-banner" class="winner-banner" style="display:none;"></div>
            </div>
            <div id="seats-area"></div>
        </div>
    </div>

    <div class="player-hud">
        <div class="my-cards-container">
            <div id="my-hand" class="poker-hand"></div>
            <div id="my-hand-eval" class="hand-eval-badge" style="display:none;"></div>
            <div id="hud-message" class="hud-message"></div>
        </div>

        <div class="controls" id="controls" style="display:none;">
            <div class="timer-bar-wrap"><div class="timer-bar" id="timer-bar"></div></div>
            <div class="control-row">
                <button class="btn-poker btn-fold" onclick="Poker.move('fold')">Passer</button>
                <button class="btn-poker btn-check" id="btn-check" onclick="Poker.move('check')">Parole</button>
                <button class="btn-poker btn-call" id="btn-call" onclick="Poker.move('call')">Suivre</button>
                <button class="btn-poker btn-allin" onclick="Poker.allIn()">Tapis !</button>
            </div>
            <div class="raise-row" id="raise-row">
                <div class="quick-bets">
                    <button type="button" onclick="Poker.quickBet('min')">Min</button>
                    <button type="button" onclick="Poker.quickBet('half')">½ pot</button>
                    <button type="button" onclick="Poker.quickBet('pot')">Pot</button>
                </div>
                <input type="range" id="raise-slider" class="raise-slider" oninput="Poker.syncRaise(this.value)">
                <input type="number" id="raise-input" class="raise-input" onchange="Poker.syncRaise(this.value)">
                <button class="btn-poker btn-raise" style="flex:0 0 auto" onclick="Poker.raise()" id="btn-raise">Relancer</button>
            </div>
        </div>

        <button id="btn-start" class="btn-start" style="display:none;"></button>
    </div>

    <div class="chat-overlay" id="chat-box">
        <button class="chat-toggle" onclick="document.getElementById('chat-box').classList.toggle('collapsed')"><?= icon('tankard') ?> Causerie de la table</button>
        <div id="chat-history"></div>
        <form onsubmit="Poker.sendChat(event)">
            <input type="text" id="chat-input" placeholder="Une parole, moussaillon…" maxlength="200" autocomplete="off">
        </form>
    </div>
</div>

<script src="<?= asset('assets/js/poker.js') ?>"></script>
