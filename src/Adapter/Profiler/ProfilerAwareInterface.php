<?php

namespace Laminas\Db\Adapter\Profiler;

interface ProfilerAwareInterface
{
    /** @return $this */
    public function setProfiler(ProfilerInterface $profiler);
}
