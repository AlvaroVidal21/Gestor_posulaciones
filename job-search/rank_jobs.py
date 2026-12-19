#!/usr/bin/env python3
"""Validate and rank the local job-search ledger without external dependencies."""

from __future__ import annotations

import argparse
import json
import re
import sys
from datetime import date
from pathlib import Path
from typing import Any


ROOT = Path(__file__).resolve().parent
CONFIG_PATH = ROOT / "config.json"
JOBS_PATH = ROOT / "jobs.json"
SCORE_KEYS = ("a", "b", "c", "d")
WEIGHT_KEYS = {
    "a": "hiring_competitiveness_a",
    "b": "professional_value_b",
    "c": "conditions_c",
    "d": "application_ease_d",
}
REQUIRED_FIELDS = ("id", "title", "company", "url", "source", "status")
ISO_DATE = re.compile(r"^\d{4}-\d{2}-\d{2}$")
SECTORS = ("privado", "publico", "todos")
PUBLIC_WEIGHT_KEY = "public_sector_priority_weights"
RUTAS_META = ("fraude_entry", "riesgo_mis", "escalon2")
RUTAS_FUERA = ("excluida", "ti_practicas")
ZONA = re.compile(r"\b(remot[oa]|lurigancho|chosica|chaclacayo|huayc[aá]n|ate|santa anita)\b", re.I)
OTRA_ZONA = re.compile(r"san juan de lurigancho", re.I)
LUGAR_GENERICO = re.compile(r"\b([aá]rea metropolitana de|lima metropolitana|lima|per[uú]|unknown)\b|\(.*?\)|[\s,.;/-]", re.I)


def read_json(path: Path) -> Any:
    try:
        return json.loads(path.read_text(encoding="utf-8"))
    except (OSError, json.JSONDecodeError) as exc:
        raise ValueError(f"Cannot read {path}: {exc}") from exc


def validar_pesos(bruto: Any, nombre: str) -> dict[str, float]:
    """Valida un juego de pesos de prioridad y lo devuelve indexado por eje."""
    if not isinstance(bruto, dict):
        raise ValueError(f"{nombre} must be an object")
    pesos: dict[str, float] = {}
    for clave, campo in WEIGHT_KEYS.items():
        valor = bruto.get(campo)
        if isinstance(valor, bool) or not isinstance(valor, (int, float)) or valor < 0:
            raise ValueError(f"{nombre}.{campo} must be a non-negative number")
        pesos[clave] = float(valor)
    if round(sum(pesos.values()), 8) != 1.0:
        raise ValueError(f"{nombre} must sum to 1.0")
    return pesos


def pesos_del_sector(config: dict[str, Any], sector: str) -> dict[str, float]:
    """Pesos de prioridad del sector pedido: el público tiene los suyos."""
    if sector == "publico":
        publicos = config.get(PUBLIC_WEIGHT_KEY)
        if publicos is None:
            raise ValueError(
                f"config.json needs {PUBLIC_WEIGHT_KEY} to rank the public sector"
            )
        return validar_pesos(publicos, PUBLIC_WEIGHT_KEY)
    return validar_pesos(config.get("priority_weights"), "priority_weights")


def validate_config(config: dict[str, Any]) -> dict[str, float]:
    if not isinstance(config, dict):
        raise ValueError("config.json must contain a JSON object")
    weights = validar_pesos(config.get("priority_weights"), "priority_weights")
    if config.get(PUBLIC_WEIGHT_KEY) is not None:
        validar_pesos(config[PUBLIC_WEIGHT_KEY], PUBLIC_WEIGHT_KEY)
    effort = config.get("default_effort_split")
    if not isinstance(effort, dict):
        raise ValueError("default_effort_split must be an object")
    for key in ("level_a_fast_entry", "level_b_target"):
        value = effort.get(key)
        if isinstance(value, bool) or not isinstance(value, (int, float)) or value < 0:
            raise ValueError(f"default_effort_split.{key} must be a non-negative number")
    if round(sum(float(effort[key]) for key in ("level_a_fast_entry", "level_b_target")), 8) != 1.0:
        raise ValueError("default_effort_split must sum to 1.0")
    return weights


def score_priority(scores: dict[str, Any], weights: dict[str, float]) -> tuple[int | None, bool]:
    parts: list[tuple[float, float]] = []
    incomplete = False
    for key in SCORE_KEYS:
        value = scores.get(key)
        if value is None:
            incomplete = True
            continue
        if isinstance(value, bool) or not isinstance(value, (int, float)) or not 0 <= value <= 100:
            raise ValueError(f"score {key.upper()} must be null or a number from 0 to 100")
        parts.append((float(value), weights[key]))
    total_weight = sum(weight for _, weight in parts)
    if total_weight == 0:
        return None, True
    value = sum(score * weight for score, weight in parts) / total_weight
    return int(value + 0.5), incomplete


def en_zona(job: dict[str, Any]) -> bool | None:
    """Indica si un puesto privado queda en la zona del usuario o es remoto.

    Devuelve None si la ficha no precisa el distrito. En el sector público la
    distancia no cuenta (strategy.md).
    """
    if job.get("employer_sector") == "public":
        return True
    lugar = OTRA_ZONA.sub("SJL", str(job.get("location") or ""))
    if ZONA.search(lugar) or re.match(r"\s*(100\s*%\s*)?remot", str(job.get("modality") or ""), re.I):
        return True
    return None if not LUGAR_GENERICO.sub("", lugar) else False


def fuera_de_meta(job: dict[str, Any]) -> bool:
    """Vacantes que no se muestran: excluidas, TI o entrada lejos de la zona."""
    ruta = job.get("ruta")
    return ruta in RUTAS_FUERA or (ruta == "escalon2" and en_zona(job) is False)


def prioridad_meta(
    job: dict[str, Any], weights: dict[str, float], config: dict[str, Any]
) -> tuple[int | None, bool]:
    """Prioridad ponderada más el ajuste por cercanía a la meta (DEC-039)."""
    prioridad, incompleta = score_priority(job.get("scores") or {}, weights)
    if prioridad is None:
        return None, incompleta
    prioridad += config.get("meta_adjustments", {}).get(job.get("ruta"), 0)
    if en_zona(job) is False:
        prioridad -= config.get("out_of_zone_penalty", 0)
    return max(0, min(100, prioridad)), incompleta


def por_comprobar(job: dict[str, Any], config: dict[str, Any], hoy: date | None = None) -> bool:
    """Indica si la ficha lleva demasiados días sin abrirse."""
    try:
        comprobada = date.fromisoformat(str(job.get("checked_on") or "")[:10])
    except ValueError:
        return True
    return ((hoy or date.today()) - comprobada).days > config.get("stale_after_days", 14)


def is_golden(job: dict[str, Any], scores: dict[str, Any], config: dict[str, Any]) -> bool:
    thresholds = config["golden_match_thresholds"]
    details = job.get("fit", {})
    return all(scores.get(k) is not None for k in SCORE_KEYS) and (
        scores["a"] >= thresholds["a_min"]
        and scores["b"] >= thresholds["b_min"]
        and scores["c"] >= thresholds["c_min"]
        and job.get("status") == "verified_open"
        and job.get("barrier") in thresholds["barriers_allowed"]
        and job.get("mandatory_gap") is False
        and details.get("documented_transferable_fit", False) is True
        and details.get("data_tasks", False) is True
        and details.get("operations_backoffice_logistics", False) is True
        and details.get("learning_path", False) is True
        and details.get("conditions_evidence_sufficient", False) is True
    )


def validate_jobs(jobs: Any) -> list[str]:
    errors: list[str] = []
    if not isinstance(jobs, list):
        return ["jobs.json must contain a JSON array"]
    seen: set[str] = set()
    for index, job in enumerate(jobs):
        prefix = f"jobs[{index}]"
        if not isinstance(job, dict):
            errors.append(f"{prefix} must be an object")
            continue
        for key in REQUIRED_FIELDS:
            if not isinstance(job.get(key), str) or not job[key].strip():
                errors.append(f"{prefix}.{key} must be a non-empty string")
        job_id = job.get("id")
        if isinstance(job_id, str):
            if job_id in seen:
                errors.append(f"{prefix}.id duplicates {job_id}")
            seen.add(job_id)
        scores = job.get("scores", {})
        if not isinstance(scores, dict):
            errors.append(f"{prefix}.scores must be an object")
        else:
            for key in SCORE_KEYS:
                value = scores.get(key)
                if value is not None and (
                    isinstance(value, bool)
                    or not isinstance(value, (int, float))
                    or not 0 <= value <= 100
                ):
                    errors.append(f"{prefix}.scores.{key} must be null or a number from 0 to 100")
        if "mandatory_gap" in job and job["mandatory_gap"] is not None and not isinstance(job["mandatory_gap"], bool):
            errors.append(f"{prefix}.mandatory_gap must be boolean or null")
        errors.extend(validate_public_fields(job, prefix))
    return errors


def validate_public_fields(job: dict[str, Any], prefix: str) -> list[str]:
    """Checks the optional public-sector fields without breaking existing entries."""
    errors: list[str] = []
    for key in ("call", "bases_url"):
        if key in job and job[key] is not None:
            if not isinstance(job[key], str) or not job[key].strip():
                errors.append(f"{prefix}.{key} must be a non-empty string when present")
    cronograma = job.get("cronograma")
    if cronograma is None:
        return errors
    if not isinstance(cronograma, list):
        return [*errors, f"{prefix}.cronograma must be a list"]
    for position, stage in enumerate(cronograma):
        label = f"{prefix}.cronograma[{position}]"
        if not isinstance(stage, dict):
            errors.append(f"{label} must be an object")
            continue
        for field_name in ("etapa", "inicio"):
            value = stage.get(field_name)
            if not isinstance(value, str) or not value.strip():
                errors.append(f"{label}.{field_name} must be a non-empty string")
        start = stage.get("inicio")
        if isinstance(start, str) and start.strip() and not ISO_DATE.match(start.strip()):
            errors.append(f"{label}.inicio must be an ISO date (YYYY-MM-DD)")
    return errors


def rank_jobs(
    jobs: list[dict[str, Any]],
    config: dict[str, Any],
    order: str,
    include_public: bool = False,
    sector: str | None = None,
) -> list[dict[str, Any]]:
    """Ranks jobs for one sector; the default private view is unchanged."""
    if sector is None:
        sector = "todos" if include_public else "privado"
    if sector not in SECTORS:
        raise ValueError(f"sector must be one of {', '.join(SECTORS)}")
    validate_config(config)
    weights = pesos_del_sector(config, sector)
    rows: list[dict[str, Any]] = []
    for job in jobs:
        if job.get("status") == "closed" or fuera_de_meta(job):
            continue
        employer_sector = job.get("employer_sector")
        if sector == "privado" and employer_sector != "private":
            continue
        if sector == "publico" and employer_sector != "public":
            continue
        scores = job.get("scores", {})
        priority, incomplete = prioridad_meta(job, weights, config)
        provisional = (
            incomplete
            or job.get("score_confidence") == "provisional"
            or job.get("mandatory_gap") is None
        )
        row = {
            "id": job["id"],
            "title": job["title"],
            "company": job["company"],
            "url": job["url"],
            "status": job["status"],
            "ruta": job.get("ruta"),
            "in_zone": en_zona(job),
            "checked_on": job.get("checked_on"),
            "needs_recheck": por_comprobar(job, config),
            "scores": scores,
            "priority": priority,
            "provisional": provisional,
            "golden_match": is_golden(job, scores, config),
            "mandatory_gap": job.get("mandatory_gap"),
            "eligible_for_priority_recommendation": job.get("mandatory_gap") is False,
        }
        if sector == "publico":
            row["call"] = job.get("call")
            row["bases_url"] = job.get("bases_url")
            row["cronograma"] = job.get("cronograma")
        rows.append(row)
    keys = {
        "priority": lambda row: row["priority"] if row["priority"] is not None else -1,
        "a": lambda row: row["scores"].get("a") if row["scores"].get("a") is not None else -1,
        "b": lambda row: row["scores"].get("b") if row["scores"].get("b") is not None else -1,
    }
    rows.sort(key=keys[order], reverse=True)
    if order == "priority":
        rows.sort(key=lambda row: (row["mandatory_gap"] is True, row["needs_recheck"]))
    limit = config.get("result_limit", 10)
    if isinstance(limit, bool) or not isinstance(limit, int) or limit < 1:
        raise ValueError("result_limit must be a positive integer")
    return rows[:limit]


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("command", choices=("validate", "rank"))
    parser.add_argument("--by", choices=("priority", "a", "b"), default="priority")
    parser.add_argument(
        "--sector",
        choices=SECTORS,
        default=None,
        help="Sector del empleador a ordenar: privado (por defecto), publico o todos.",
    )
    parser.add_argument(
        "--include-public",
        action="store_true",
        help="include public-sector listings only when the user explicitly requested them",
    )
    args = parser.parse_args()
    try:
        config = read_json(CONFIG_PATH)
        jobs = read_json(JOBS_PATH)
        validate_config(config)
        errors = validate_jobs(jobs)
        if errors:
            raise ValueError("\n".join(errors))
        if args.command == "validate":
            print(f"Configuration valid; {len(jobs)} saved job(s) validated.")
        else:
            print(json.dumps(
                rank_jobs(jobs, config, args.by, args.include_public, args.sector),
                ensure_ascii=False,
                indent=2,
            ))
        return 0
    except (ValueError, KeyError) as exc:
        print(str(exc), file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())

