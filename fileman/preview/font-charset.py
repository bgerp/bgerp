"""Print the selected FreeType face's encoded character ranges in fc-query format."""
import ctypes as ct
import ctypes.util
import os
import sys


def main(path, index):
    candidates = [ctypes.util.find_library("freetype"), "libfreetype.so.6", "libfreetype.6.dylib"]
    if os.name == "nt":
        candidates.insert(0, os.path.join(os.path.dirname(sys.executable), "libfreetype-6.dll"))
    for name in filter(None, candidates):
        try:
            ft = ct.CDLL(name)
            break
        except OSError:
            continue
    else:
        return 1

    library, face = ct.c_void_p(), ct.c_void_p()
    if ft.FT_Init_FreeType(ct.byref(library)):
        return 1
    try:
        if ft.FT_New_Face(library, os.fsencode(path), ct.c_long(index), ct.byref(face)):
            return 1
        # Prefer Unicode, retaining the default charmap for older symbol fonts.
        if ft.FT_Select_Charmap(face, 0x756e6963):
            ft.FT_Select_Charmap(face, 0x73796d62)  # Microsoft symbol cmap
        ft.FT_Get_First_Char.restype = ft.FT_Get_Next_Char.restype = ct.c_ulong
        glyph = ct.c_uint()
        code = ft.FT_Get_First_Char(face, ct.byref(glyph))
        start = end = None
        ranges = []
        while glyph.value and code <= 0x10ffff:
            if end is None or code != end + 1:
                if start is not None:
                    ranges.append((start, end))
                start = code
            end = code
            code = ft.FT_Get_Next_Char(face, ct.c_ulong(code), ct.byref(glyph))
        if start is not None:
            ranges.append((start, end))
        print(" ".join(f"{a:x}-{b:x}" if a != b else f"{a:x}" for a, b in ranges))
    finally:
        if face:
            ft.FT_Done_Face(face)
        ft.FT_Done_FreeType(library)
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1], int(sys.argv[2])))
