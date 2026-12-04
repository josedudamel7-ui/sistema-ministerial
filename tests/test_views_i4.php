<?php
declare(strict_types=1);
session_start();
$mensaje = 'Prueba';
$tipoMensaje = 'info';
$periodo = ['mes'=>10,'anio'=>2026,'estado_periodo'=>'ABIERTO'];
$informe = ['id_informe'=>42,'estado_informe'=>'ENVIADO','nombre_region'=>'CENTRO OCCIDENTAL','nombre_persona_crea'=>'Coordinación Regional','pais_equipo'=>'Venezuela'];
$ctx = ['nombre_usuario'=>'Usuario','apellido_usuario'=>'Prueba','nombre_rol'=>'COORDINACIÓN NACIONAL','id_rol'=>2,'nombre_region'=>'CAPITAL'];
$categorias = [
  1=>'Transporte',2=>'Alimentos',3=>'Medicinas',4=>'Insumos médicos',5=>'Material bíblico',
  6=>'Impresión de documentos',7=>'Artículos de aseo',8=>'Artículos de aseo personal',9=>'Papelería',
  10=>'Internet y telefonía',11=>'Artículos de oficina',12=>'Utensilios de cocina',
  13=>'Productos químicos para elaboración de artículos de limpieza',14=>'Lencería',15=>'Fotocopia',16=>'Ropa',17=>'Otros'
];
$campos = [];
$detalles = [];
foreach ($categorias as $id=>$etiqueta) {
  $campos[$id] = ['id_categoria_gasto'=>$id,'id_campo_gasto_4'=>$id,'etiqueta'=>$etiqueta,'etiqueta_ui'=>$etiqueta,'clave'=>'categoria_'.$id,'orden'=>$id];
  $detalles[] = ['id_detalle_gasto'=>100+$id,'id_categoria_gasto'=>$id,'id_campo_gasto_4'=>$id,'etiqueta'=>$etiqueta,'monto'=>'0.00','monto_efectivo'=>'0.00','monto_calculado'=>null,'monto_final'=>null];
}
$registro = ['id_registro'=>55,'numero'=>1,'nombre_procedencia'=>'Iglesia de prueba','nombre_efectivo'=>'Iglesia de prueba corregida','detalles'=>$detalles];
$datos = ['contexto'=>$ctx,'informe'=>$informe,'periodo'=>$periodo,'fuentes'=>[1=>['id_fuente_4'=>1,'nombre'=>'IGLESIA','campos'=>$campos,'registros'=>[$registro]]],'puede_editar_revision'=>true,'revision'=>['estado_revision'=>'PENDIENTE']];
$modo = 'revision';
ob_start(); require dirname(__DIR__).'/views/informes/informe4_detalle.php'; $html = ob_get_clean();
foreach (['name="nombres[55]"','name="montos[101]"','name="motivos_nombre[55]"','name="motivos_monto[101]"','Material bíblico','Productos químicos para elaboración de artículos de limpieza','Otros'] as $needle) {
  if (strpos($html, $needle) === false) { fwrite(STDERR, "Missing UI contract: {$needle}\n"); exit(1); }
}
if (substr_count($html, 'name="montos[') < 17) { fwrite(STDERR, "Expected 17 editable category fields for the source row.\n"); exit(1); }
if (strpos($html, 'MATERIAL BIBLICO (2)') !== false || strpos($html, 'Envases') !== false) { fwrite(STDERR, "The view must use only the canonical 17-category catalog.\n"); exit(1); }
if (strpos($html, 'action="/informes/gastos/revisar"') === false || strpos($html, 'Marcar como revisado') === false) { fwrite(STDERR, "The review page must show the separate mark-as-reviewed action while review is pending and editable.\n"); exit(1); }
if (strpos($html, 'validarAntesDeMarcarRevisado()') === false || strpos($html, 'Guardar correcciones de revisión') === false) { fwrite(STDERR, "The view must prevent closing a review that still has unsaved edits.\n"); exit(1); }
echo "Review-view contract passed: 17 canonical categories, correction reasons, and mark-as-reviewed workflow are present.\n";


// Contrato de vista para el consolidado nacional editable.
$informe['estado_informe'] = 'BORRADOR';
$informe['nombre_region'] = 'NACIONAL';
$ctx['id_rol'] = 2;
$ctx['nombre_rol'] = 'COORDINACIÓN NACIONAL';
$regionalDetalles = [];
$nacionalDetalles = [];
foreach ($categorias as $id => $etiqueta) {
  $regionalDetalles[] = ['id_detalle_gasto'=>100+$id,'id_categoria_gasto'=>$id,'id_campo_gasto_4'=>$id,'etiqueta'=>$etiqueta,'monto'=>'10.00','monto_efectivo'=>'10.00','monto_calculado'=>null,'monto_final'=>null];
  $nacionalDetalles[] = ['id_detalle_gasto'=>200+$id,'id_categoria_gasto'=>$id,'id_campo_gasto_4'=>$id,'etiqueta'=>$etiqueta,'monto'=>'5.00','monto_efectivo'=>'5.00','monto_calculado'=>null,'monto_final'=>null];
}
$datos = [
  'contexto'=>$ctx,
  'informe'=>$informe,
  'periodo'=>$periodo,
  'fuentes'=>[1=>[
    'id_fuente_4'=>1,'nombre'=>'IGLESIA','campos'=>$campos,
    'registros'=>[
      ['id_registro'=>55,'numero'=>1,'nombre_procedencia'=>'Iglesia regional','nombre_efectivo'=>'Iglesia regional','region_origen'=>'CENTRO OCCIDENTAL','id_informe_origen'=>88,'es_fila_nacional'=>0,'detalles'=>$regionalDetalles],
      ['id_registro'=>99,'numero'=>2,'nombre_procedencia'=>'Fondo nacional adicional','nombre_efectivo'=>'Fondo nacional adicional','region_origen'=>null,'id_informe_origen'=>null,'es_fila_nacional'=>1,'detalles'=>$nacionalDetalles],
    ],
  ]],
  'puede_editar_nacional'=>true,
  'puede_editar'=>false,
  'es_nacional'=>true,
];
$modo = 'detalle';
ob_start(); require dirname(__DIR__).'/views/informes/informe4_detalle.php'; $htmlNacional = ob_get_clean();
foreach ([
  "action=\"/informes/gastos/nacional/guardar-filas\"",
  'name="filas_nacionales_existentes[99][nombre_procedencia]"',
  'name="montos_nacionales_existentes[201]"',
  'name="registros_nacionales[1][n1][nombre_procedencia]"',
  'name="montos_nacionales[1][n1][1]"',
  'data-add-row-national="1"',
  'FILA ADICIONAL DE COORDINACIÓN NACIONAL',
  'name="motivos_montos_nacionales[201]"',
] as $needle) {
  if (strpos($htmlNacional, $needle) === false) { fwrite(STDERR, "Missing national edit contract: {$needle}\n"); exit(1); }
}
if (strpos($htmlNacional, 'name="montos_nacionales_existentes[101]"') !== false) {
  fwrite(STDERR, "Regional source amounts must remain read-only in the national consolidated view.\n"); exit(1);
}
if (strpos($htmlNacional, 'name="registros[1]') !== false || strpos($htmlNacional, 'name="montos[101]"') !== false) {
  fwrite(STDERR, "The national view must not expose regional rows to the regional replacement form.\n"); exit(1);
}
echo "National-edit view contract passed: regional rows read-only, national rows editable with reasons, and new rows can be added by section.\n";
