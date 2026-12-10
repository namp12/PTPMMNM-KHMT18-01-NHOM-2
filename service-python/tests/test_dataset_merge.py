import sys
from pathlib import Path

TRAIN_DIR = Path(__file__).resolve().parents[1] / "train"
sys.path.insert(0, str(TRAIN_DIR))

from merge_datasets import build_merged_dataset, collect_labeled_images, validate_yolo_labels
from train_yolo import group_split_by_object


def test_collect_labeled_images_supports_yolo_split_layout(tmp_path):
    image = tmp_path / "images" / "train" / "part_01.jpg"
    label = tmp_path / "labels" / "train" / "part_01.txt"
    image.parent.mkdir(parents=True)
    label.parent.mkdir(parents=True)
    image.write_bytes(b"image")
    label.write_text("0 0.5 0.5 0.2 0.2", encoding="utf-8")

    assert collect_labeled_images([tmp_path]) == [(image, label)]


def test_group_split_keeps_training_and_validation_groups_for_small_datasets():
    images = [Path(f"object_{index}_view.jpg") for index in range(2)]

    splits = group_split_by_object(images)

    assert len(splits["train"]) == 1
    assert len(splits["val"]) == 1
    assert not splits["test"]


def test_group_split_assigns_single_group_to_training():
    splits = group_split_by_object([Path("object_01_view.jpg")])

    assert len(splits["train"]) == 1
    assert not splits["val"]
    assert not splits["test"]


def test_validate_yolo_labels_reports_invalid_class_and_box(tmp_path):
    image = tmp_path / "part_01.jpg"
    label = tmp_path / "part_01.txt"
    label.write_text("6 1.2 0.5 0 0.2\n", encoding="utf-8")

    errors = validate_yolo_labels([(image, label)], class_count=6)

    assert len(errors) == 2
    assert "class id 6" in errors[0]
    assert "normalized box values" in errors[1]


def test_merge_rejects_invalid_labels_before_creating_output(tmp_path):
    image = tmp_path / "source" / "part_01.jpg"
    label = image.with_suffix(".txt")
    image.parent.mkdir()
    image.write_bytes(b"image")
    label.write_text("not-a-class 0.5 0.5 0.2 0.2\n", encoding="utf-8")
    output = tmp_path / "merged"

    try:
        build_merged_dataset([image.parent], None, output, ["defect"])
    except ValueError as exc:
        assert "invalid YOLO label" in str(exc)
    else:
        raise AssertionError("Invalid labels should prevent dataset generation")

    assert not output.exists()
