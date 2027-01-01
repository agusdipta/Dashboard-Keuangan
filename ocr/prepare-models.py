"""Menyiapkan model PaddleOCR untuk scan-worker.js. Hanya perlu dijalankan saat mengganti model.

  pip install numpy onnx pyyaml
  python ocr/prepare-models.py PP-OCRv6_tiny_det_onnx_infer.tar PP-OCRv6_tiny_rec_onnx_infer.tar ocr

Alamat unduhan, apa saja yang diubah, dan langkah mengganti model ada di ocr/README.md.
"""
import hashlib
import pathlib
import sys
import tarfile

import numpy as np
import onnx
import yaml
from onnx import TensorProto, helper, numpy_helper

ASCII = [chr(code) for code in range(33, 127)]


def open_archive(path):
    with tarfile.open(path) as archive:
        files = {member.name.rsplit("/", 1)[-1]: archive.extractfile(member).read() for member in archive if member.isfile()}
    return onnx.load_from_string(files["inference.onnx"]), yaml.safe_load(files["inference.yml"])


def keep_ascii(model, characters):
    """Sisakan 96 keluaran: 0 = kosong, lalu kode ASCII 32 sampai 126 berurutan."""
    outputs = len(characters) + 2  # kosong di depan, spasi di belakang
    columns = [0, outputs - 1] + [characters.index(character) + 1 for character in ASCII]
    for weights in model.graph.initializer:
        values = numpy_helper.to_array(weights)
        if values.shape and values.shape[-1] == outputs:
            weights.CopyFrom(numpy_helper.from_array(values[..., columns].copy(), weights.name))
    model.graph.output[0].type.tensor_type.shape.dim[2].dim_value = len(columns)
    del model.graph.value_info[:]  # catatan ukuran lama; dihitung ulang saat model dimuat


def halve_precision(model):
    """Simpan bobot sebagai float16. Saat model dimuat, simpul Cast mengembalikannya ke float32."""
    graph = model.graph
    casts = []
    for weights in list(graph.initializer):
        values = numpy_helper.to_array(weights)
        if values.dtype != np.float32 or values.size < 64:
            continue
        small = values.astype(np.float16)
        assert np.isfinite(small).all(), weights.name
        graph.initializer.remove(weights)
        graph.initializer.append(numpy_helper.from_array(small, weights.name + ".f16"))
        casts.append(helper.make_node("Cast", [weights.name + ".f16"], [weights.name], name=weights.name + ".cast", to=TensorProto.FLOAT))
    for node in reversed(casts):
        graph.node.insert(0, node)
    replaced = {node.output[0] for node in casts}
    for entry in [entry for entry in graph.input if entry.name in replaced]:
        graph.input.remove(entry)


def save(model, path):
    onnx.checker.check_model(model)
    data = model.SerializeToString()
    path.write_bytes(data)
    print(path, len(data), "byte, sha256", hashlib.sha256(data).hexdigest())


if __name__ == "__main__":
    detector, _ = open_archive(sys.argv[1])
    recognizer, config = open_archive(sys.argv[2])
    target = pathlib.Path(sys.argv[3])
    keep_ascii(recognizer, config["PostProcess"]["character_dict"])
    halve_precision(detector)
    halve_precision(recognizer)
    save(detector, target / "PP-OCRv6_tiny_det.onnx")
    save(recognizer, target / "PP-OCRv6_tiny_rec_ascii.onnx")
