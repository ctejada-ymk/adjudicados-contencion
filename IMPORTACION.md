# Importación de registros (CSV y Excel)

Guía de uso del botón **Importar** del panel y de cómo interpreta el sistema cada dato. El detalle técnico está en [DECISIONES.md](DECISIONES.md), sección 14.

## Antes de empezar

- Pueden importar los roles con permiso de edición. Cada uno solo importa los campos de su grupo.
- Formatos: `.csv`, `.xlsx` y `.xls`, hasta 5 MB, 5000 filas y 200 columnas.
- Se lee **solo la primera hoja**. La primera fila con datos debe tener los nombres de las columnas.
- **Cada archivo se importa una sola vez.** El sistema no detecta repetidos: si se vuelve a importar, los registros se duplican.

## Pasos

1. En el panel, tocar **Importar** y elegir el archivo.
2. Revisar las columnas. Las que coinciden se emparejan solas; el resto se elige a mano o se deja en **No importar / Ignorar**.
3. Revisar la **vista previa**: filas válidas, filas con errores y valores que quedan vacíos.
4. Tocar **Confirmar importación**. Las filas con errores se omiten; las demás se crean.

## Campos automáticos (no se importan)

| Campo | Cómo se completa |
| --- | --- |
| ID | El sistema genera uno nuevo. El ID de la planilla **no se conserva** (decisión de producto del 30/12/2026). |
| Fecha de comunicación a los 45 días | Fecha de envío a los 30 días + 15 días |
| Fecha a los 60 días | Fecha a los 45 días + 15 días |
| Fecha de comunicación a los 65 días | Fecha a los 60 días + 15 días |

Si **Fecha de envío a los 30 días** está vacía, las otras tres también quedan vacías hasta que se cargue.

## Cómo se interpretan los valores

| Tipo de campo | Se acepta | Se toma como vacío | Rechaza la fila |
| --- | --- | --- | --- |
| Fecha | `dd/mm/aaaa`, `dd-mm-aa`, `aaaa-mm-dd` y fechas de Excel | `0`, números de 1 a 3 cifras (`15`, `30`) y fechas anteriores a 1903 | Fechas inexistentes (`31/02/2026`) o texto |
| Lista y casillas | Las opciones del campo, sin distinguir mayúsculas ni acentos | `0`, salvo que sea una opción del campo | Cualquier otra opción |
| Número | Enteros y decimales | `0`, solo en campos del sistema | Texto |
| Texto y teléfono | Cualquier texto dentro del largo máximo | `0`, solo en campos del sistema | Texto demasiado largo |

En los campos agregados desde **Administración**, el `0` de texto o número se conserva porque puede ser un dato real.

## Problemas frecuentes

| Mensaje o síntoma | Causa y solución |
| --- | --- |
| `Fecha inválida en «…»: «0»` | La planilla tiene fórmulas que dejan `0` en celdas vacías. Resuelto en la v1.0.7: verificar en **Novedades** que esté publicada. |
| `Opción inválida en «…»` | El valor no figura entre las opciones del campo. Corregirlo en la planilla. |
| Aparece otro error después de corregir uno | La vista previa muestra solo el primer error de cada fila. |
| La columna **Restricción** queda sin asignar | Es un campo retirado desde la v1.0.17: ya no se importa. El resto del archivo se importa normalmente. |
| La columna ID o las fechas de 45, 60 y 65 días aparecen sin emparejar | Es normal: son campos automáticos. |

## Caso resuelto: planilla con ceros (30/12/2026)

- **Problema:** se rechazaban todas las filas de un Excel con `0` en fechas y listas vacías, y `15` en una fecha calculada a partir de una celda vacía.
- **Causa:** el importador trataba esos restos de fórmulas como datos.
- **Solución:** `importar_es_relleno()` en `src/importar.php` los toma como vacíos y la vista previa informa cuántos son (commit `abb7657`).
