# The CI runner as a 2-CPU Linux container: the one place the amphp 204 flake reproduced (session 6).
#
#   docker build -t oriel-ci-repro dev/ci-repro
#   docker run -d --name oriel-repro --cpuset-cpus=0,1 oriel-ci-repro sleep infinity
#   (--cpuset-cpus=0,1 gives nproc 2, so paratest starts 2 workers as CI's "Parallel: 2 processes" does.
#   The flake reproduced under the earlier --cpus=2 form, a CPU quota that leaves nproc at the host's count
#   and so ran 14 workers: docker run -d --name oriel-repro --cpus=2 oriel-ci-repro sleep infinity)
#   (cd .. && COPYFILE_DISABLE=1 tar -cf - oriel oriel-vue3 oriel-playground) | docker exec -i oriel-repro tar -xf - -C /work
#   docker exec oriel-repro find /work -name '._*' -delete
#   docker exec -d oriel-repro sh -c 'yes > /dev/null & yes > /dev/null'
#   docker exec -w /work/oriel-playground oriel-repro php vendor/bin/pest --testsuite=Browser --parallel
FROM mcr.microsoft.com/playwright:v1.61.1-noble

ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update && apt-get install -y software-properties-common rsync && add-apt-repository -y ppa:ondrej/php && apt-get update && \
    apt-get install -y php8.5-cli php8.5-sqlite3 php8.5-mbstring php8.5-xml php8.5-curl php8.5-intl php8.5-xdebug php8.5-bcmath php8.5-gd php8.5-zip

RUN echo 'xdebug.mode=coverage' > /etc/php/8.5/cli/conf.d/99-xdebug-ci.ini

WORKDIR /work
