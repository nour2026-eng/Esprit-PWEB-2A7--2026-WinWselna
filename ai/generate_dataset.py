"""
ai/generate_dataset.py — builds a realistic SIMULATED history of public projects (data/projects_history.csv).

Why simulated: the platform does not have years of real municipal projects yet. Each simulated project has a
hidden "team efficiency"; bigger budgets, longer durations and more milestones make delays more likely. We look
at every project at a random moment of its life (like the model will do with a real project today) and record
what really happened at the end: late or not, and by how many days. Retraining on real data later only means
replacing this CSV.

Run:  .venv\\Scripts\\python.exe generate_dataset.py
"""
import os

import numpy as np
import pandas as pd

from features import FEATURES

RNG = np.random.default_rng(2026)
N = 4000


def simulate_one() -> dict:
    budget_m = float(np.clip(RNG.lognormal(mean=0.6, sigma=1.0), 0.05, 80))            # 0.05 .. 80 M TND
    duration_days = int(np.clip(RNG.normal(150 + 70 * np.log1p(budget_m), 90), 45, 1500))
    milestones = int(np.clip(round(2 + np.log1p(budget_m) * 2 + RNG.normal(0, 1.5)), 1, 15))

    # hidden team efficiency: < 1 means slower than planned. Big and long projects are harder.
    efficiency = RNG.lognormal(mean=0.0, sigma=0.22)
    efficiency /= 1 + 0.05 * np.log1p(budget_m) + 0.00012 * duration_days + 0.012 * milestones
    efficiency = float(np.clip(efficiency * 1.08, 0.35, 1.6))

    # real total duration and final delay
    actual_days = duration_days / efficiency * RNG.normal(1.0, 0.06)
    delay_days = max(0.0, actual_days - duration_days)
    is_late = int(delay_days > 0.05 * duration_days)            # more than 5 % over the plan = late

    # observation moment (today, for this project): 0 = not started … 1.3 = after the planned end
    elapsed_ratio = float(np.clip(RNG.uniform(-0.1, 1.3), 0.0, 1.3))
    active = int(elapsed_ratio > 0)
    progress = float(np.clip(elapsed_ratio * efficiency + RNG.normal(0, 0.05), 0.0, 1.0))
    if not active:
        progress = 0.0

    # milestones: those due by now vs. those done
    due = min(milestones, int(round(milestones * min(elapsed_ratio, 1.0))))
    done = min(milestones, int(round(milestones * progress)))
    late = max(0, due - done)

    return {
        "budget_m": round(budget_m, 3),
        "duration_days": duration_days,
        "elapsed_ratio": round(elapsed_ratio, 3),
        "progress": round(progress, 3),
        "schedule_gap": round(elapsed_ratio - progress, 3),
        "milestones": milestones,
        "late_ratio": round(late / milestones, 3),
        "active": active,
        "is_late": is_late,
        "delay_days": round(delay_days),
    }


def main() -> None:
    rows = [simulate_one() for _ in range(N)]
    df = pd.DataFrame(rows, columns=FEATURES + ["is_late", "delay_days"])
    os.makedirs(os.path.join(os.path.dirname(__file__), "data"), exist_ok=True)
    out = os.path.join(os.path.dirname(__file__), "data", "projects_history.csv")
    df.to_csv(out, index=False)
    print(f"{len(df)} simulated projects -> {out}")
    print(f"late projects: {df.is_late.mean():.0%} · average delay when late: {df[df.is_late == 1].delay_days.mean():.0f} days")


if __name__ == "__main__":
    main()
