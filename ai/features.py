"""
ai/features.py — the features used by the delay model (shared by the dataset generator, training and the API).

A project is described at the moment it is observed (today) by these numbers:
  budget_m        budget in millions of TND
  duration_days   planned duration (planned_end - start_date)
  elapsed_ratio   part of the planned duration already elapsed (0 = not started, 1 = planned end reached)
  progress        progress of the project, 0..1 (done milestones / milestones)
  schedule_gap    elapsed_ratio - progress   (> 0 = behind schedule, < 0 = ahead)
  milestones      number of milestones
  late_ratio      milestones whose due date is passed but not done / milestones
  active          1 if the works have started (status In progress), else 0

The PHP side (Controller/ProjectAiController.php) computes exactly the same numbers from the database.
"""

FEATURES = [
    "budget_m",
    "duration_days",
    "elapsed_ratio",
    "progress",
    "schedule_gap",
    "milestones",
    "late_ratio",
    "active",
]

# Human-readable names, used to explain a prediction ("main factors")
LABELS = {
    "budget_m": "Budget size",
    "duration_days": "Planned duration",
    "elapsed_ratio": "Time already elapsed",
    "progress": "Progress",
    "schedule_gap": "Behind schedule (time used vs. work done)",
    "milestones": "Number of milestones",
    "late_ratio": "Late milestones",
    "active": "Works in progress",
}
