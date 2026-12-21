.PHONY: package
package:
	msgfmt literary-universe/languages/literary-universe-cs_CZ.po -o literary-universe/languages/literary-universe-cs_CZ.mo
	zip -q -FS -r literary-universe.zip literary-universe
