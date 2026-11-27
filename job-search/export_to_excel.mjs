import fs from "node:fs/promises";
import path from "node:path";
import { createRequire } from "node:module";
import { fileURLToPath } from "node:url";

const here = path.dirname(fileURLToPath(import.meta.url));
const runtimeRoot = "/tmp/job-search-excel-runtime";
const bundledModules = "/home/alva/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules";
const nodeModules = path.join(runtimeRoot, "node_modules");

try {
  await fs.access(nodeModules);
} catch {
  await fs.mkdir(runtimeRoot, { recursive: true });
  await fs.symlink(bundledModules, nodeModules, "dir");
}

const require = createRequire(path.join(runtimeRoot, "package.json"));
const { FileBlob, SpreadsheetFile, Workbook } = require("@oai/artifact-tool");
const [jobs, config] = await Promise.all([
  fs.readFile(path.join(here, "jobs.json"), "utf8").then(JSON.parse),
  fs.readFile(path.join(here, "config.json"), "utf8").then(JSON.parse),
]);

const outputPath = path.join(here, "resultados_busqueda_laboral.xlsx");
const workbook = Workbook.create();
const vacancies = workbook.worksheets.add("Vacantes");
const detail = workbook.worksheets.add("Detalle");
const settings = workbook.worksheets.add("Config");
const font = "Arial";
const ink = "#1F3A5F";
const accent = "#DCE6F1";
const muted = "#5B6573";
const priorityWeights = [
  config.priority_weights.hiring_competitiveness_a,
  config.priority_weights.professional_value_b,
  config.priority_weights.conditions_c,
  config.priority_weights.application_ease_d,
];

function priorityScore(job) {
  const scores = job.scores ?? {};
  const values = [scores.a, scores.b, scores.c, scores.d];
  const parts = values.flatMap((value, index) =>
    typeof value === "number" ? [[value, priorityWeights[index]]] : [],
  );
  const weight = parts.reduce((total, part) => total + part[1], 0);
  if (!weight) return null;
  return Math.floor(parts.reduce((total, part) => total + part[0] * part[1], 0) / weight + 0.5);
}

const orderedJobs = jobs
  .map((job, index) => ({ job, index, priority: priorityScore(job) }))
  .sort((left, right) => (right.priority ?? -1) - (left.priority ?? -1) || left.index - right.index)
  .map(({ job }) => job);

vacancies.showGridLines = false;
vacancies.tabColor = ink;
vacancies.getRange("A2").values = [["Búsqueda laboral privada | Vacantes"]];
vacancies.getRange("A3").values = [[
  "Vista rápida ordenada por prioridad. Revisa Detalle para ver fuentes, brechas y advertencias antes de postular.",
]];
detail.showGridLines = false;
detail.tabColor = accent;
detail.getRange("A2").values = [["Búsqueda laboral privada | Detalle de vacantes"]];
detail.getRange("A3").values = [[
  "Puntajes comparativos, no probabilidades estadísticas. Las vacantes se verifican en la fecha indicada.",
]];

const summaryHeaders = [
  "Prioridad", "Contratación (A)", "Valor profesional (B)", "Condiciones (C)",
  "Facilidad (D)", "Confianza de puntuación", "Golden Match", "Nivel", "Puesto",
  "Empresa", "Modalidad", "Ubicación", "Salario publicado", "Estado", "Recomendación",
];
const detailHeaders = [
  "Prioridad", "Contratación (A)", "Valor profesional (B)", "Condiciones (C)",
  "Facilidad (D)", "Confianza de puntuación", "Golden Match", "Estado", "Nivel",
  "Puesto", "Empresa", "Modalidad", "Ubicación", "Salario publicado", "Fuente",
  "Verificada", "Enlace de vacante", "Barrera", "Brecha obligatoria",
  "Encaje documentado", "Brechas y advertencias", "Recomendación",
];
const startRow = 5;
const dataStart = startRow + 1;
const detailLastColumn = "V";
const endRow = startRow + Math.max(jobs.length, 1);

vacancies.getRange(`A${startRow}:O${startRow}`).values = [summaryHeaders];
detail.getRange(`A${startRow}:V${startRow}`).values = [detailHeaders];

function scoreText(score) {
  return score === null || score === undefined ? null : score;
}

function joined(items) {
  return Array.isArray(items) && items.length ? items.join("\n") : "";
}

function sectorLabel(job) {
  if (job.status === "closed") return "Cerrada";
  if (job.status === "verified_open") return "Verificada / abierta";
  return "Pista por verificar";
}

function barrierLabel(value) {
  return ({ low: "Baja", moderate: "Moderada", high: "Alta", unknown: "Por confirmar" })[value] ?? "Por confirmar";
}

function goldenMatch(job) {
  const s = job.scores ?? {};
  const fit = job.fit ?? {};
  const threshold = config.golden_match_thresholds;
  return s.a >= threshold.a_min
    && s.b >= threshold.b_min
    && s.c >= threshold.c_min
    && job.status === "verified_open"
    && threshold.barriers_allowed.includes(job.barrier)
    && job.mandatory_gap === false
    && fit.documented_transferable_fit === true
    && fit.data_tasks === true
    && fit.operations_backoffice_logistics === true
    && fit.learning_path === true
    && fit.conditions_evidence_sufficient === true;
}

const rows = orderedJobs.map((job) => {
  const score = job.scores ?? {};
  const fit = job.fit ?? {};
  const notes = [
    ...(job.gaps ?? []),
    ...(job.warnings ?? []),
    ...Object.values(job.score_notes ?? []),
  ];
  const fitEvidence = [
    ...(job.evidence ?? []),
    fit.documented_transferable_fit ? "Experiencia transferible documentada." : "",
    fit.data_tasks ? "Incluye tareas de datos/información." : "",
    fit.operations_backoffice_logistics ? "Relacionada con operaciones/Back Office/logística." : "",
    fit.learning_path ? "Hay una vía de aprendizaje identificada." : "",
  ].filter(Boolean);
  return [
    null,
    scoreText(score.a),
    scoreText(score.b),
    scoreText(score.c),
    scoreText(score.d),
    job.score_confidence === "provisional" || job.mandatory_gap == null ? "Provisional" : "Completa",
    goldenMatch(job) ? "Sí" : "No",
    sectorLabel(job),
    ({ A: "A · Inserción rápida", B: "B · Objetivo", intersection: "Intersección A/B" })[job.level] ?? "",
    job.title ?? "",
    job.company ?? "",
    job.modality ?? "No publicada",
    job.location ?? "No publicada",
    job.salary_text ?? "No publicado",
    job.source ?? "",
    job.checked_on ? new Date(`${job.checked_on}T12:00:00Z`) : null,
    job.url ?? "",
    barrierLabel(job.barrier),
    job.mandatory_gap === true ? "Sí" : job.mandatory_gap === false ? "No" : "Por confirmar",
    joined(fitEvidence),
    joined(notes),
    job.recommendation ?? "Falta evaluar",
  ];
});

const summaryRows = orderedJobs.map((job) => {
  const score = job.scores ?? {};
  return [
    null,
    scoreText(score.a),
    scoreText(score.b),
    scoreText(score.c),
    scoreText(score.d),
    job.score_confidence === "provisional" || job.mandatory_gap == null ? "Provisional" : "Completa",
    goldenMatch(job) ? "Sí" : "No",
    ({ A: "A · Inserción rápida", B: "B · Objetivo", intersection: "Intersección A/B" })[job.level] ?? "",
    job.title ?? "",
    job.company ?? "",
    job.modality ?? "No publicada",
    job.location ?? "No publicada",
    job.salary_text ?? "No publicado",
    sectorLabel(job),
    job.recommendation ?? "Falta evaluar",
  ];
});

if (rows.length) {
  vacancies.getRange(`A${dataStart}:O${endRow}`).values = summaryRows;
  detail.getRange(`A${dataStart}:V${endRow}`).values = rows;
  const formulas = orderedJobs.map((_, index) => {
    const row = dataStart + index;
    return [
      `=IF(COUNT(B${row}:E${row})=0,"",ROUND((B${row}*Config!$E$6+C${row}*Config!$E$7+D${row}*Config!$E$8+E${row}*Config!$E$9)/(IF(ISNUMBER(B${row}),Config!$E$6,0)+IF(ISNUMBER(C${row}),Config!$E$7,0)+IF(ISNUMBER(D${row}),Config!$E$8,0)+IF(ISNUMBER(E${row}),Config!$E$9,0)),0))`,
    ];
  });
  vacancies.getRange(`A${dataStart}:A${endRow}`).formulas = formulas;
  detail.getRange(`A${dataStart}:A${endRow}`).formulas = formulas;
}

const configRows = [
  ["Búsqueda laboral privada | Criterios"],
  ["Reparto de esfuerzo. En una búsqueda general orienta la exploración, no fuerza completar resultados."],
  [],
  ["Esfuerzo de búsqueda", "Proporción", "", "Pesos de prioridad", "Proporción"],
  ["Nivel A · Inserción rápida", config.default_effort_split.level_a_fast_entry],
  ["Nivel B · Empleo objetivo", config.default_effort_split.level_b_target],
  ["", "", "", "Condiciones (C)", config.priority_weights.conditions_c],
  ["", "", "", "Facilidad de postulación (D)", config.priority_weights.application_ease_d],
  [],
  ["Prioridad de postulación", "40% A + 35% B + 15% C + 10% D. El resultado se calcula en la pestaña Vacantes y se redondea al entero más cercano."],
  [],
  ["GOLDEN MATCH", "Contratación ≥ 80, valor profesional ≥ 75, condiciones ≥ 60, barrera baja/moderada, experiencia sustentada y uso de datos en operaciones/back office/logística, aprendizaje y sin excluyentes incumplidos."],
  [],
  ["Actualización", "Las vacantes se exportan desde job-search/jobs.json. Edita los pesos en job-search/config.json y vuelve a exportar para conservar los cambios."],
];
settings.showGridLines = false;
settings.tabColor = accent;
settings.getRange(`A2:E${configRows.length + 1}`).values = configRows;
settings.getRange("D6:E7").values = [
  ["Contratación (A)", config.priority_weights.hiring_competitiveness_a],
  ["Valor profesional (B)", config.priority_weights.professional_value_b],
];

vacancies.getRange("A2:O2").format.font = { name: font, size: 15, bold: true, color: ink };
vacancies.getRange("A3:O3").format.font = { name: font, size: 10, italic: true, color: muted };
vacancies.getRange(`A${startRow}:O${startRow}`).format = {
  fill: ink,
  font: { name: font, size: 10, bold: true, color: "#FFFFFF" },
  horizontalAlignment: "center",
  verticalAlignment: "center",
  wrapText: true,
};
vacancies.getRange(`A${dataStart}:O${endRow}`).format = {
  font: { name: font, size: 10, color: "#263238" },
  verticalAlignment: "center",
  wrapText: true,
};
vacancies.getRange(`A${startRow}:O${endRow}`).format.borders = {
  insideHorizontal: { style: "thin", color: "#D9E0E8" },
  bottom: { style: "thin", color: "#D9E0E8" },
};
vacancies.getRange(`A${startRow}:O${startRow}`).format.rowHeight = 38;
if (jobs.length) vacancies.getRange(`A${dataStart}:O${endRow}`).format.rowHeight = 52;
vacancies.getRange(`A${dataStart}:E${endRow}`).format.horizontalAlignment = "center";

const summaryWidths = {
  A: 12, B: 15, C: 18, D: 14, E: 14, F: 23, G: 15, H: 22, I: 37, J: 30,
  K: 38, L: 23, M: 40, N: 21, O: 58,
};
for (const [column, width] of Object.entries(summaryWidths)) {
  vacancies.getRange(`${column}1:${column}${endRow}`).format.columnWidth = width;
}
vacancies.freezePanes.freezeRows(startRow);
if (jobs.length) {
  const table = vacancies.tables.add(`A${startRow}:O${endRow}`, true, "VacantesTable");
  table.style = "TableStyleMedium2";
  vacancies.getRange(`A${dataStart}:A${endRow}`).conditionalFormats.add("colorScale", {
    colors: ["#FCE8E6", "#FFF4CC", "#E2F0D9"],
    thresholds: ["min", "50%", "max"],
  });
}

detail.getRange(`A2:${detailLastColumn}2`).format.font = { name: font, size: 15, bold: true, color: ink };
detail.getRange(`A3:${detailLastColumn}3`).format.font = { name: font, size: 10, italic: true, color: muted };
detail.getRange(`A${startRow}:V${startRow}`).format = {
  fill: ink,
  font: { name: font, size: 10, bold: true, color: "#FFFFFF" },
  horizontalAlignment: "center",
  verticalAlignment: "center",
  wrapText: true,
};
detail.getRange(`A${dataStart}:V${endRow}`).format = {
  font: { name: font, size: 10, color: "#263238" },
  verticalAlignment: "center",
  wrapText: true,
};
detail.getRange(`A${startRow}:V${endRow}`).format.borders = {
  insideHorizontal: { style: "thin", color: "#D9E0E8" },
  bottom: { style: "thin", color: "#D9E0E8" },
};
detail.getRange(`A${startRow}:V${startRow}`).format.rowHeight = 38;
if (jobs.length) detail.getRange(`A${dataStart}:V${endRow}`).format.rowHeight = 82;
detail.getRange(`A${dataStart}:E${endRow}`).format.horizontalAlignment = "center";
detail.getRange(`P${dataStart}:P${endRow}`).format.numberFormat = "dd/mm/yyyy";

const detailWidths = {
  A: 12, B: 14, C: 17, D: 14, E: 13, F: 23, G: 15, H: 20, I: 23, J: 36, K: 31,
  L: 38, M: 22, N: 36, O: 18, P: 14, Q: 56, R: 14, S: 19, T: 56, U: 60, V: 54,
};
for (const [column, width] of Object.entries(detailWidths)) {
  detail.getRange(`${column}1:${column}${endRow}`).format.columnWidth = width;
}
detail.freezePanes.freezeRows(startRow);
if (jobs.length) {
  const detailTable = detail.tables.add(`A${startRow}:V${endRow}`, true, "DetalleTable");
  detailTable.style = "TableStyleMedium2";
  detail.getRange(`A${dataStart}:A${endRow}`).conditionalFormats.add("colorScale", {
    colors: ["#FCE8E6", "#FFF4CC", "#E2F0D9"],
    thresholds: ["min", "50%", "max"],
  });
}

settings.getRange("A2:E2").format.font = { name: font, size: 15, bold: true, color: ink };
settings.getRange("A3:E3").format.font = { name: font, size: 10, italic: true, color: muted };
settings.getRange("A5:E5").format = {
  fill: ink,
  font: { name: font, size: 10, bold: true, color: "#FFFFFF" },
  verticalAlignment: "center",
  wrapText: true,
};
settings.getRange("A6:B7").format = { font: { name: font, size: 10, color: "#263238" }, verticalAlignment: "center" };
settings.getRange("D6:E9").format = { font: { name: font, size: 10, color: "#263238" }, verticalAlignment: "center" };
settings.getRange("B6:B7").format.numberFormat = "0%";
settings.getRange("E6:E9").format.numberFormat = "0%";
settings.getRange("A6:B7").format.borders = { insideHorizontal: { style: "thin", color: "#D9E0E8" } };
settings.getRange("D6:E9").format.borders = { insideHorizontal: { style: "thin", color: "#D9E0E8" } };
settings.getRange("A11:B11").format.font = { name: font, size: 10, bold: true, color: ink };
settings.getRange("A13:B13").format.font = { name: font, size: 10, bold: true, color: ink };
settings.getRange("A15:B15").format.font = { name: font, size: 10, bold: true, color: ink };
settings.getRange("B11:B15").format.wrapText = true;
settings.getRange("A1:E16").format.verticalAlignment = "center";
settings.getRange("A1:A15").format.columnWidth = 31;
settings.getRange("B1:B15").format.columnWidth = 78;
settings.getRange("C1:C15").format.columnWidth = 4;
settings.getRange("D1:D15").format.columnWidth = 32;
settings.getRange("E1:E15").format.columnWidth = 16;
settings.getRange("A11:B15").format.rowHeight = 42;

workbook.recalculate();
const check = await workbook.inspect({
  kind: "sheet,table,formula",
  range: "A1:V8",
  include: "values,formulas",
  maxChars: 5000,
  tableMaxRows: 8,
  tableMaxCols: 21,
});
console.log(check.ndjson);
const formulaErrors = await workbook.inspect({
  kind: "match",
  searchTerm: "#REF!|#DIV/0!|#VALUE!|#NAME\\?|#N/A|#NUM!|#NULL!|#SPILL!|#CALC!",
  options: { useRegex: true, maxResults: 100 },
  summary: "formula error scan",
});
console.log(formulaErrors.ndjson);

for (const sheetName of ["Vacantes", "Detalle", "Config"]) {
  const preview = await workbook.render({ sheetName, autoCrop: "all", scale: 1, format: "png" });
  await fs.writeFile(path.join(runtimeRoot, `preview_${sheetName.toLowerCase()}.png`), new Uint8Array(await preview.arrayBuffer()));
}
const xlsx = await SpreadsheetFile.exportXlsx(workbook);
await xlsx.save(outputPath);
const reopened = await SpreadsheetFile.importXlsx(await FileBlob.load(outputPath));
const savedPriority = reopened.worksheets.getItem("Vacantes").getRange("A6").values[0][0];
const expectedPriority = orderedJobs.length ? priorityScore(orderedJobs[0]) : null;
if (expectedPriority !== null && Number(savedPriority) !== expectedPriority) {
  throw new Error(`Saved workbook priority check failed: expected ${expectedPriority}, got ${savedPriority}`);
}
await fs.unlink(`${outputPath}.inspect.ndjson`).catch(() => {});
console.log(`Saved ${outputPath}`);
