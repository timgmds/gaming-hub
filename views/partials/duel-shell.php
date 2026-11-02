<?php
/**
 * Écran d'attente + bandeau de partie des duels en ligne (utilisé par duel.js).
 * @var string $waitingArt  illustration de l'écran d'attente
 */
$waitingArt ??= 'ship';
?>
<div id="duel-waiting" class="card text-center" hidden>
    <div class="waiting-art"><?= art($waitingArt, '') ?></div>
    <h2>En attente d'un adversaire…</h2>
    <p class="hand">la longue-vue balaie l'horizon</p>

    <div id="duel-code-box" class="code-box" hidden>
        <p class="eyebrow">Code de la salle</p>
        <div class="code-value" id="duel-code">-----</div>
        <button type="button" class="btn btn-sm btn-sea" data-duel-copy><?= icon('link') ?>Copier le lien d'invitation</button>
    </div>

    <div class="invite-box">
        <h3 class="mb-1">Inviter un matelot</h3>
        <div class="stack" id="duel-invite-list"><p class="muted">Chargement…</p></div>
    </div>

    <button type="button" class="btn mt-2" data-duel-leave><?= icon('x') ?>Annuler</button>
</div>

<div id="duel-hud" hidden>
    <div class="duel-bar">
        <div class="duel-player"><span class="seal seal-sm seal-sea"><?= e(initials(getUsername())) ?></span><span id="duel-me">Toi</span></div>
        <div id="duel-turn" class="game-status">…</div>
        <div class="duel-player opp"><span id="duel-opp">…</span><span class="seal seal-sm">?</span></div>
    </div>
    <div id="duel-away" class="alert alert-warning" hidden>
        <span></span>
        <button type="button" class="btn btn-sm btn-gold" data-duel-claim style="margin-left:auto">Réclamer la victoire</button>
    </div>
</div>
