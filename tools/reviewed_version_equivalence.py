"""Byte-exact numeric bootstrap version equivalence, CI coverage only.

No generic PHP normalization, executable change approval, or release authorization.
A prior reviewed Git blob must match every byte except the two version values.
"""
import hashlib
import re

PATH = "wp-content/plugins/mad4b-site-control-plane/mad4b-site-control-plane.php"
VERSION = rb"(0|[1-9][0-9]{0,5})\.(0|[1-9][0-9]{0,5})\.(0|[1-9][0-9]{0,5})"
HEADER = re.compile(rb"^ \* Version: (" + VERSION + rb")$", re.M)
CONSTANT = re.compile(rb"^define\( 'MAD4B_SCP_VERSION', '(" + VERSION + rb")' \);$", re.M)
HINT = re.compile(r"(?<![\d.])(?:0|[1-9]\d{0,5})\.(?:0|[1-9]\d{0,5})\.(?:0|[1-9]\d{0,5})(?!\d|\.\d)")


def git_blob(data):
    return hashlib.sha1(b"blob " + str(len(data)).encode("ascii") + b"\0" + data).hexdigest()


def version_tuple(version):
    return tuple(int(x) for x in version.split(b"."))


def version_spans(data):
    headers, constants = list(HEADER.finditer(data)), list(CONSTANT.finditer(data))
    if len(headers) != 1 or len(constants) != 1:
        return None
    header, constant = headers[0], constants[0]
    version = header.group(1)
    if version != constant.group(1) or data.count(version) != 2:
        return None
    return version, header.span(1), constant.span(1)


def replace_version(data, target):
    found = version_spans(data)
    if found is None or not re.fullmatch(VERSION, target):
        return None
    _, a, b = found
    for start, end in sorted((a, b), reverse=True):
        data = data[:start] + target + data[end:]
    return data if version_spans(data) is not None else None


def version_only_forward(before, after):
    old, new = version_spans(before), version_spans(after)
    return bool(old and new and version_tuple(new[0]) > version_tuple(old[0])
                and replace_version(after, old[0]) == before)


def reviewed_version_equivalence(path, data, records):
    """Return original review + exact reconstructed bytes; hints never grant trust.

    Historical review rationales already contain release numbers. Extract them
    only as candidate values for reconstructing an exact reviewed Git blob.
    Matching the complete blob hash is mandatory. No new per-release entry.
    """
    if path != PATH:
        return None
    parsed = version_spans(data)
    if not parsed:
        return None
    current = parsed[0]
    matches = []
    for record in records:
        if (record.get("path") != path
                or record.get("status") != "reviewed_for_ci_only"
                or record.get("production_authorized") is not False
                or record.get("live_evidence_required") is not True
                or not record.get("regression_tests")
                or not re.fullmatch(r"[a-f0-9]{40}", str(record.get("source_blob_sha", "")))):
            continue
        hints = set(HINT.findall(str(record.get("review_rationale", "")) + " "
                                 + str(record.get("execution_note", ""))))
        for hint in hints:
            prior = hint.encode("ascii")
            if version_tuple(prior) >= version_tuple(current):
                continue
            restored = replace_version(data, prior)
            if restored is not None and git_blob(restored) == record["source_blob_sha"]:
                matches.append((version_tuple(prior), record, restored))
    if not matches:
        return None
    # Prefer the most recent proven equivalent historical source.
    return max(matches, key=lambda item: item[0])[1:]


def self_test():
    before = b"<?php\n/**\n * Version: 0.4.148\n */\ndefine( 'MAD4B_SCP_VERSION', '0.4.148' );\nboot();\n"
    after = replace_version(before, b"0.4.149")
    record = {"path": PATH, "source_blob_sha": git_blob(before),
              "status": "reviewed_for_ci_only", "production_authorized": False,
              "live_evidence_required": True, "regression_tests": ["tests/a.py"],
              "review_rationale": "Exact reviewed source 0.4.148"}
    assert version_only_forward(before, after)
    assert reviewed_version_equivalence(PATH, after, [record]) == (record, before)
    # A sentence-ending full stop is punctuation, not a fourth version field.
    punctuated = dict(record, review_rationale="Exact reviewed source 0.4.148. Prior unchanged.")
    assert reviewed_version_equivalence(PATH, after, [punctuated]) == (punctuated, before)
    for invalid in ("0.4.148.1", "10.4.148", "0.4.1480", "0.0.4.148"):
        assert reviewed_version_equivalence(PATH, after, [dict(record, review_rationale=invalid)]) is None
    assert reviewed_version_equivalence(PATH, after+b"// changed executable source", [punctuated]) is None

    later = replace_version(after, b"0.4.200")
    assert reviewed_version_equivalence(PATH, later, [record]) == (record, before)
    for bad in (after.replace(b"boot();", b"other();"), after + b"// extra\n",
                after.replace(b"Version: 0.4.149", b"Version: 0.4.150"),
                after + b"echo '0.4.149';", before):
        assert not version_only_forward(before, bad)
        assert reviewed_version_equivalence(PATH, bad, [record]) is None
    for bad in (dict(record, production_authorized=True),
                dict(record, live_evidence_required=False),
                dict(record, source_blob_sha="a" * 40),
                dict(record, regression_tests=[])):
        assert reviewed_version_equivalence(PATH, after, [bad]) is None
    assert reviewed_version_equivalence("another.php", after, [record]) is None
    print("REVIEWED_VERSION_EQUIVALENCE: PASS")


if __name__ == "__main__":
    self_test()
