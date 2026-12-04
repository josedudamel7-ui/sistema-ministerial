<?php
// Acceso al Informe 4 para Coordinación Regional y Coordinación Nacional.
$idRolInforme4 = (int) ($_SESSION['id_rol'] ?? 0);
if (in_array($idRolInforme4, [2, 3], true)): ?>
<section class="card report4-card" aria-labelledby="report4-title">
    <div class="report4-copy">
        <div class="card-heading-icon report4-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24"><path d="M3 21h18M5 21V7l7-4 7 4v14M9 21v-7h6v7M8 9h.01M12 9h.01M16 9h.01"></path></svg>
        </div>
        <div>
            <h2 id="report4-title">Informe 4: Matriz de gastos</h2>
            <p>Consulta el estado y las tareas de la Matriz de gastos que corresponden a tu nivel de coordinación.</p>
        </div>
    </div>
    <a class="button report4-button" href="#seguimiento-informes" data-tipo-filtro="4" aria-label="Filtrar el seguimiento por Informe 4">
        Ver en la tabla
        <svg viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"></path></svg>
    </a>
</section>
<?php endif; ?>
