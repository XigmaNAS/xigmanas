PORTNAME=		python312
PORTVERSION=	${PYTHON_MAJOR_VER}
PORTREVISION=	0
CATEGORIES=	lang python

COMMENT=	Interpreted object-oriented programming language
MAINTAINER=	zoon01@xigmanas.com

USES=		python:run

DISTFILES=
NO_BUILD=	yes
NO_PKG_REGISTER= yes
#ALWAYS_BUILD_DEPENDS= yes
DEPENDS_TARGET=	clean build stage
# CVE-2025-15366 (imaplib) and CVE-2025-15367 (poplib) are not fixed in the
# python 3.12 branch. files/security holds backports of the upstream fixes.
# The version number stays the same, so the vulnerability check of the
# lang/python312 port has to be disabled too. Remove this and files/security
# when a fixed version is available.
DISABLE_VULNERABILITIES=yes
DEPENDS_ARGS+=	DISABLE_VULNERABILITIES=yes EXTRA_PATCHES=${.CURDIR}/files/security

BUILD_DEPENDS=	${NONEXISTENT}:lang/python312
DEP_STAGEDIR=	${PORTSDIR}/lang/python312/work/stage

# To test python, run samba-tool in XigmaNAS

do-install:
# XigmaNAS® install
	@echo "Start install to ${XIGMANAS_ROOTFS}"
# bin
.for file in python3.12
	@${INSTALL_PROGRAM} -v ${DEP_STAGEDIR}${PREFIX}/bin/${file} ${XIGMANAS_ROOTFS}/usr/local/bin
.endfor
# lib
	@${MKDIR} -p ${XIGMANAS_ROOTFS}${PREFIX}/lib/python3.12
	${CP} -Rpv ${DEP_STAGEDIR}${PREFIX}/lib/python3.12/$${file} ${XIGMANAS_ROOTFS}${PREFIX}/lib/python3.12; \
	${CP} -Rpv ${DEP_STAGEDIR}${PREFIX}/lib/libpython3.12.so* ${XIGMANAS_ROOTFS}/usr/local/lib
	find ${XIGMANAS_ROOTFS}/usr/local/lib/libpython3.12.so.1.0-gdb.py -delete
	find ${XIGMANAS_ROOTFS}/usr/local/lib/python3.12/site-packages/README.txt -delete
# XigmaNAS® end install
	@echo "End install to ${XIGMANAS_ROOTFS}"

.include <bsd.port.mk>
